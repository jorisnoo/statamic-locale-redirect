<?php

use Illuminate\Http\Request;
use Statamic\Facades\Data;
use Statamic\Facades\Site;
use Statamic\StaticCaching\Cacher;
use Statamic\StaticCaching\UrlExcluder;

beforeEach(function () {
    config([
        'statamic.system.multisite' => true,
        'statamic.editions.pro' => true,
        'statamic.static_caching.strategy' => 'half',
        'statamic.static_caching.ignore_query_strings' => true,
    ]);

    Site::setSites([
        'en' => ['name' => 'English', 'url' => '/en', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => '/fr', 'locale' => 'fr_FR'],
    ]);
});

function isStaticallyCached(string $url): bool
{
    return app(Cacher::class)->hasCachedPage(Request::create($url));
}

test('site homes stay cacheable', function () {
    $this->get('/en');
    $this->get('/fr');

    expect(isStaticallyCached('http://localhost/en'))->toBeTrue()
        ->and(isStaticallyCached('http://localhost/fr'))->toBeTrue();
});

test('the root is never served from the static cache', function () {
    $this->get('/?locale_redirect=off')->assertNotFound();

    expect(isStaticallyCached('http://localhost/'))->toBeFalse();
    $this->get('/', ['Accept-Language' => 'fr'])->assertRedirect('/fr');
});

test('configured exclusions still apply', function () {
    config(['statamic.static_caching.exclude.urls' => ['/private']]);

    expect(app(UrlExcluder::class)->isExcluded('http://localhost/en/private'))->toBeTrue()
        ->and(app(UrlExcluder::class)->isExcluded('http://localhost/en/public'))->toBeFalse();
});

test('only unclaimed migration misses bypass the static cache', function () {
    config(['statamic.locale-redirect.redirect_unprefixed' => true]);

    $this->get('/missing')->assertNotFound();
    $this->get('/fr/missing')->assertNotFound();
    $this->get('http://other.test/missing')->assertNotFound();

    expect(isStaticallyCached('http://localhost/missing'))->toBeFalse()
        ->and(isStaticallyCached('http://localhost/fr/missing'))->toBeTrue()
        ->and(isStaticallyCached('http://other.test/missing'))->toBeTrue();

    config(['statamic.locale-redirect.redirect_unprefixed' => false]);
    $this->get('http://localhost/missing')->assertNotFound();
    expect(isStaticallyCached('http://localhost/missing'))->toBeTrue();
});

test('a successful response at an unclaimed path stays cacheable', function () {
    config(['statamic.locale-redirect.redirect_unprefixed' => true]);
    Data::shouldReceive('findByRequestUrl')->once()->andReturn(response('Custom page'));

    $this->get('/custom')->assertOk()->assertSee('Custom page');
    expect(isStaticallyCached('http://localhost/custom'))->toBeTrue();
});

test('retrying a missing old link never stores its 404 under the shared query key', function () {
    config(['statamic.locale-redirect.redirect_unprefixed' => true]);

    $this->get('/about?x=1')->assertNotFound();
    expect(isStaticallyCached('http://localhost/about'))->toBeFalse();

    $this->get('/about')->assertNotFound();
    expect(isStaticallyCached('http://localhost/about'))->toBeFalse();
});
