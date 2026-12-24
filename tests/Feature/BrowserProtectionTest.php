<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SafeHtml;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Schutz-Kopfzeilen, https hinter dem Reverse Proxy und einfaches HTML aus Eingaben. */
class BrowserProtectionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_kopfzeilen_und_einmalwert(): void
    {
        $r = $this->get('/syslogin')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Referrer-Policy')->assertHeaderMissing('Strict-Transport-Security');
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $r->headers->get('Content-Security-Policy'));

        $u = User::create(['username' => 'bp-'.Str::random(6), 'name' => 'Bp', 'tier' => 'admin']);
        foreach (['/', '/people', '/admin/roles', '/admin/system'] as $url) {
            $r = $this->actingAs($u)->get($url)->assertOk();
            $this->assertSame(1, preg_match("/script-src 'self' 'nonce-([^']+)'/", (string) $r->headers->get('Content-Security-Policy'), $m));
            preg_match_all('/<script\b[^>]*>/', (string) $r->getContent(), $tags);
            $this->assertNotEmpty($tags[0]);
            foreach ($tags[0] as $tag) {
                $this->assertStringContainsString('nonce="'.$m[1].'"', $tag, $url);
            }
        }
    }

    /** Der Browser führt sie wegen der Kopfzeilen nicht aus: data-confirm, data-autosubmit, data-print verwenden. */
    public function test_vorlagen_ohne_ereignis_attribute(): void
    {
        foreach ([...glob(resource_path('views/*/*.blade.php')), ...glob(resource_path('views/*/*/*.blade.php')), ...glob(resource_path('views/*.blade.php'))] as $file) {
            $this->assertDoesNotMatchRegularExpression('/\son(click|change|submit|load|error|input|key\w+|focus|blur|mouse\w+)=["\']/', (string) file_get_contents($file), $file);
        }
    }

    public function test_https_hinter_dem_reverse_proxy(): void
    {
        config(['app.url' => 'https://portal.example.test', 'session.secure' => null, 'easychurch.hsts' => 100]);
        $r = $this->get('http://portal.example.test/syslogin')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=100');
        $this->assertStringContainsString('action="https://portal.example.test/login"', (string) $r->getContent());
        $this->assertTrue($r->getCookie(config('session.cookie'), false)->isSecure());

        // Interne Adresse ohne https bleibt benutzbar
        config(['session.secure' => null]);
        $r = $this->get('http://192.0.2.10/syslogin')->assertOk();
        $this->assertStringContainsString('action="http://192.0.2.10/login"', (string) $r->getContent());
        $this->assertFalse($r->getCookie(config('session.cookie'), false)->isSecure());
    }

    public function test_nur_vertraute_proxys_melden_die_adresse_des_besuchers(): void
    {
        \Illuminate\Support\Facades\Route::get('/_ip', fn (\Illuminate\Http\Request $r) => $r->ip().' '.$r->getScheme().' '.$r->getHost());
        $headers = ['X-Forwarded-For' => '203.0.113.5', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'boese.example'];
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get('http://localhost/_ip', $headers)->assertSee('203.0.113.5 https localhost');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.3'])->get('http://localhost/_ip', $headers)->assertSee('198.51.100.3 http localhost');
    }

    public function test_einfaches_html(): void
    {
        $this->assertSame('<p>Grüezi <b>alle</b> &amp; «du»<br></p><ul><li>eins</li></ul>', SafeHtml::clean('<p class="x" style="color:red">Grüezi <b>alle</b> &amp; «du»<br/></p><ul><li>eins</li></ul>'));
        $this->assertSame('<a href="https://example.ch/?a=1&amp;b=2" rel="noopener noreferrer">Link</a>', SafeHtml::clean('<a target="_blank" href="https://example.ch/?a=1&b=2">Link</a>'));
        $this->assertSame('<a href="/events#x" rel="noopener noreferrer">x</a>', SafeHtml::clean('<a href="/events#x">x</a>'));
        $this->assertSame('1 &lt; 2', SafeHtml::clean('1 < 2'));
        $this->assertSame('', SafeHtml::clean(null));
        foreach (['<a href="java&#10;script:alert(1)">x</a>', "<a href='&#1;javascript:alert(1)'>x</a>", '<a href=javascript:alert(1)>x</a>', '<a href="data:text/html,x">x</a>',
            '<b/onclick=alert(1)>x</b>', '<p title="><script>alert(1)</script>">x</p>', '<svg><script>alert(1)</script></svg>x', '<img src=x onerror=alert(1)>x', '<scr<script>ipt>alert(1)</script>x',
            '<math><mtext><mglyph><style><img src=x onerror=alert(1)>', "<b \"='\" onmouseover=alert(1)>x</b>", '<a href="//x" onfocus=alert(1) autofocus>x</a>', '<!--><img src=x onerror=alert(1)>-->x'] as $bad) {
            $clean = SafeHtml::clean($bad);
            $this->assertDoesNotMatchRegularExpression('/<(?!\/?(p|br|b|a|ul|li)\b)|<[^>]*\son\w+=|href="(java|data)/i', $clean, $bad);
        }
    }

    public function test_alte_infoseiten_werden_beim_anzeigen_gefiltert(): void
    {
        DB::table('portal_news')->insert(['id' => (string) Str::uuid7(), 'title' => 'Alt', 'body_html' => '<p/onclick=alert(77)>Text</p>', 'is_visible' => true, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $u = User::create(['username' => 'bp-'.Str::random(6), 'name' => 'Bp', 'tier' => 'staff']);
        $this->actingAs($u)->get('/')->assertOk()->assertDontSee('alert(77)', false);
    }
}
