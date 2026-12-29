<?php

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\StaticCaching\Cacher;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(PreventsSavingStacheItemsToDisk::class);

beforeEach(function () {
    config(['statamic.system.multisite' => true]);
    config(['statamic.editions.pro' => true]);
    config(['statamic.locale-redirect.redirect_unprefixed' => true]);

    Site::setSites([
        'de' => ['name' => 'Deutsch', 'url' => '/de', 'locale' => 'de_CH'],
        'en' => ['name' => 'English', 'url' => '/en', 'locale' => 'en_US'],
    ]);

    Collection::make('pages')->routes('{slug}')->sites(['de', 'en'])->save();

    Entry::make()->collection('pages')->locale('de')->slug('about')->data(['title' => 'About'])->save();
    Entry::make()->collection('pages')->locale('de')->slug('draft')->data(['title' => 'Draft'])->published(false)->save();
});

test('it redirects an unprefixed url to the default site entry', function () {
    $this->get('/about')
        ->assertRedirect('/de/about')
        ->assertStatus(301);
});

test('it preserves query parameters', function () {
    $this->get('/about?utm_source=newsletter')
        ->assertRedirect('/de/about?utm_source=newsletter');
});

test('it does nothing when disabled', function () {
    config(['statamic.locale-redirect.redirect_unprefixed' => false]);

    expect($this->get('/about')->status())->not->toBe(301);
});

test('it does not redirect unpublished entries', function () {
    $this->get('/draft')->assertNotFound();
});

test('it lets unknown urls fall through', function () {
    $this->get('/missing')->assertNotFound();
});

test('a page cached before the site moved redirects to its new prefix', function () {
    config(['statamic.static_caching.strategy' => 'half']);
    Site::get('de')->set('url', '/');
    Entry::findByUri('/about', 'de')->set('template', 'welcome')->save();

    $this->get('/about')->assertOk();
    expect(app(Cacher::class)->hasCachedPage(Request::create('http://localhost/about')))->toBeTrue();

    Site::get('de')->set('url', '/de');
    $this->get('/about')->assertStatus(301)->assertRedirect('/de/about');
    $this->head('/about')->assertStatus(301)->assertRedirect('/de/about');
});

test('a 404 cached on another port cannot hide a published old link', function () {
    config([
        'app.url' => 'http://localhost:8001',
        'statamic.static_caching.strategy' => 'half',
        'statamic.static_caching.ignore_query_strings' => false,
    ]);

    $other = 'http://localhost/about?x=1';
    $this->get($other)->assertNotFound();
    expect(app(Cacher::class)->hasCachedPage(Request::create($other)))->toBeTrue();

    $this->get('http://localhost:8001/about?x=1')->assertStatus(301)
        ->assertHeader('Location', 'http://localhost:8001/de/about?x=1');
});

test('an old link redirects as soon as its entry is published', function ($slug) {
    config(['statamic.static_caching.strategy' => 'half']);
    $path = '/' . $slug;
    $entry = Entry::findByUri($path, 'de');

    if ($entry?->published()) {
        $this->get($path)->assertStatus(301);
        $entry->published(false)->save();
    }

    $this->get($path)->assertNotFound();

    $entry ??= Entry::make()->collection('pages')->locale('de')->slug($slug);
    $entry->set('template', 'welcome')->published(true)->save();

    $this->get($path)->assertStatus(301)->assertRedirect('/de' . $path);
    $this->get('/de' . $path)->assertOk();
})->with([
    'draft' => 'draft',
    'republished' => 'about',
    'newly created' => 'missing',
]);

test('publishing while the 404 is being rendered does not leave a stale response', function () {
    config(['statamic.static_caching.strategy' => 'half']);
    app(ExceptionHandler::class)->renderable(function (NotFoundHttpException $exception) {
        Entry::findByUri('/draft', 'de')->published(true)->save();

        return response('Custom error page', 404);
    });

    $this->get('/draft')->assertNotFound()->assertSee('Custom error page');
    $this->get('/draft')->assertStatus(301)->assertRedirect('/de/draft');
});

test('a scheduled old link starts redirecting without a save or cache clear', function () {
    config(['statamic.static_caching.strategy' => 'half']);
    Collection::make('news')->routes('news/{slug}')->sites(['de'])
        ->dated(true)->futureDateBehavior('private')->save();
    Entry::make()->collection('news')->locale('de')->slug('update')->date(now()->addDay())->save();

    $this->get('/news/update')->assertNotFound();
    $this->travel(30)->days();

    $this->get('/news/update')->assertStatus(301)->assertRedirect('/de/news/update');
});

test('cached misses cannot hide query variants of an old link', function ($ignoreQuery) {
    config([
        'statamic.static_caching.strategy' => 'half',
        'statamic.static_caching.ignore_query_strings' => $ignoreQuery,
    ]);
    $this->get('/draft?x=a%20b&x=c&flag')->assertNotFound();
    Entry::findByUri('/draft', 'de')->published(true)->save();

    $this->head('/draft?x=a%20b&x=c&flag')->assertStatus(301)
        ->assertHeader('Location', 'http://localhost/de/draft?x=a%20b&x=c&flag');
    $this->get('/draft')->assertStatus(301)->assertRedirect('/de/draft');
})->with([true, false]);

test('old links on a custom port recover when background recaching normalizes the url', function () {
    config([
        'app.url' => 'http://localhost:8001',
        'statamic.static_caching.strategy' => 'half',
        'statamic.static_caching.background_recache' => true,
    ]);

    $this->get('http://localhost:8001/draft?x=1')->assertNotFound();
    Entry::findByUri('/draft', 'de')->published(true)->save();

    $this->get('http://localhost:8001/draft?x=1')->assertStatus(301)
        ->assertHeader('Location', 'http://localhost:8001/de/draft?x=1');
});

test('it leaves prefixed urls alone', function () {
    expect($this->get('/de/about')->status())->not->toBe(301);
    $this->get('/de/missing')->assertNotFound();
});

test('it only redirects safe methods', function () {
    expect($this->post('/about')->status())->not->toBe(301);
});

test('it leaves the root to the locale redirect', function () {
    $this->get('/', ['Accept-Language' => 'en'])
        ->assertRedirect('/en')
        ->assertStatus(302);
});

test('root site ownership takes precedence even when the default site has a matching entry', function () {
    Site::get('en')->set('url', '/');
    Entry::make()->collection('pages')->locale('en')->slug('about')
        ->data(['redirect' => '/root-site-page'])->save();
    $this->get('/about')->assertStatus(302)->assertRedirect('/root-site-page');
});

test('a default site still rooted at slash never redirects its pages to themselves', function () {
    Site::get('de')->set('url', '/');
    $entry = Entry::findByUri('/about', 'de');
    $entry->set('redirect', '/root-page')->save();
    $this->get('/about')->assertStatus(302)->assertRedirect('/root-page');
});

test('migration is restricted to the old origin including scheme and port', function ($otherOrigin) {
    $this->get($otherOrigin . '/about')->assertNotFound();
})->with(['http://other.test', 'https://localhost', 'http://localhost:8001']);

test('head requests retain repeated query pairs unmodified', function () {
    $this->head('/about?x=a%20b&x=c&flag')->assertStatus(301)
        ->assertHeader('Location', 'http://localhost/de/about?x=a%20b&x=c&flag');
});

test('options is not a migration or language negotiation request', function () {
    $this->options('/about')->assertNotFound();
    $this->options('/')->assertNotFound();
});

test('entry redirects retain their own target and status after migration', function () {
    $entry = Entry::findByUri('/about', 'de');
    $entry->set('redirect', ['url' => '/new?edition=2#today', 'status' => 302])->save();
    $this->get('/about?x=1&x=2')->assertStatus(301)->assertRedirect('/de/about?x=1&x=2');
    $this->get('/de/about?x=1&x=2')->assertStatus(302)->assertRedirect('/new?edition=2#today');
});

test('mounted applications migrate to the canonical prefix exactly once', function ($siteUrl) {
    config(['app.url' => 'http://localhost/install']);
    Site::get('de')->set('url', $siteUrl);
    $this->withServerVariables([
        'SCRIPT_NAME' => '/install/index.php',
        'SCRIPT_FILENAME' => '/srv/install/index.php',
    ])->get('http://localhost/install/about?x=1&x=2')->assertStatus(301)
        ->assertHeader('Location', 'http://localhost/install/de/about?x=1&x=2');
})->with(['/de', 'http://localhost/install/de']);
