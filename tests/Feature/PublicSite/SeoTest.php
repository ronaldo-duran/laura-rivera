<?php

namespace Tests\Feature\PublicSite;

use App\Models\News;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_is_valid_xml_and_lists_pages_and_news(): void
    {
        $news = News::factory()->create();
        $draft = News::factory()->draft()->create();

        $response = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString('application/xml', $response->headers->get('Content-Type'));

        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml, 'El sitemap no es XML válido');

        $locs = collect();
        foreach ($xml->url as $u) {
            $locs->push((string) $u->loc);
        }
        $this->assertTrue($locs->contains(route('home')));
        $this->assertTrue($locs->contains(route('about')));
        $this->assertTrue($locs->contains(route('news.show', $news)));
        $this->assertFalse($locs->contains(route('news.show', $draft)));
    }

    public function test_robots_allows_ai_crawlers_and_blocks_admin(): void
    {
        $body = $this->get('/robots.txt')->assertOk()->getContent();

        foreach (['GPTBot', 'ClaudeBot', 'Google-Extended', 'PerplexityBot'] as $bot) {
            $this->assertStringContainsString("User-agent: {$bot}", $body);
        }
        $this->assertStringContainsString('Disallow: /admin', $body);
        $this->assertStringContainsString('Sitemap: '.route('sitemap'), $body);
    }

    public function test_llms_txt_contains_factual_bio_and_unescaped_text(): void
    {
        News::factory()->create(['title' => 'Encuentro "Rosario Seguro"']);

        $response = $this->get('/llms.txt')->assertOk();
        $body = $response->getContent();

        $this->assertStringContainsString('text/plain', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('# Laura Milagros Rivera Rodríguez', $body);
        $this->assertStringContainsString('Secretaria de Vivienda y Ambiente', $body);
        $this->assertStringContainsString('Encuentro "Rosario Seguro"', $body);
        $this->assertStringNotContainsString('&quot;', $body);
        $this->assertStringNotContainsStringIgnoringCase('candidata', $body);
    }

    public function test_pages_have_unique_titles_and_descriptions(): void
    {
        $titles = [];
        foreach (['/', '/quien-es-laura', '/vision-del-municipio', '/noticias'] as $uri) {
            $html = $this->get($uri)->getContent();
            preg_match('/<title>(.*?)<\/title>/s', $html, $t);
            preg_match('/<meta name="description" content="(.*?)">/s', $html, $d);
            $this->assertNotEmpty($t[1] ?? null, "Sin <title> en {$uri}");
            $this->assertNotEmpty($d[1] ?? null, "Sin description en {$uri}");
            $titles[] = $t[1];
        }

        $this->assertSame(count($titles), count(array_unique($titles)));
    }

    /**
     * Longitud de la meta descripción en cada página pública.
     * Bing y Google marcan como error las descripciones demasiado largas o
     * cortas; la franja recomendada es ~120–160 caracteres. Estas descripciones
     * son fijas (config o @section), así que exigimos la franja completa.
     */
    public function test_static_meta_descriptions_are_within_recommended_length(): void
    {
        config(['laura.donaciones.activas' => true]);

        $uris = [
            '/',
            '/quien-es-laura',
            '/vision-del-municipio',
            '/noticias',
            '/voluntarios',
            '/donar',
            '/terminos-y-condiciones',
            '/politica-de-privacidad',
        ];

        foreach ($uris as $uri) {
            $length = $this->metaDescriptionLength($uri);

            $this->assertGreaterThanOrEqual(120, $length, "Descripción demasiado corta en {$uri} ({$length} caracteres)");
            $this->assertLessThanOrEqual(160, $length, "Descripción demasiado larga en {$uri} ({$length} caracteres)");
        }
    }

    /**
     * La descripción de un artículo sale del contenido que escribe el equipo,
     * así que aunque sea muy largo nunca debe superar el máximo de Bing (160).
     */
    public function test_news_article_description_is_capped_for_long_content(): void
    {
        $news = News::factory()->create([
            'summary' => null,
            'body' => str_repeat('Recorrido por los barrios y veredas de Villa del Rosario. ', 20),
        ]);

        $length = $this->metaDescriptionLength(route('news.show', $news));

        $this->assertGreaterThanOrEqual(25, $length, "Descripción demasiado corta en la noticia ({$length} caracteres)");
        $this->assertLessThanOrEqual(160, $length, "Descripción demasiado larga en la noticia ({$length} caracteres)");
    }

    private function metaDescriptionLength(string $uri): int
    {
        $html = $this->get($uri)->assertOk()->getContent();
        preg_match('/<meta name="description" content="(.*?)">/s', $html, $d);
        $this->assertNotEmpty($d[1] ?? null, "Sin description en {$uri}");

        // Lo que ve el buscador: entidades HTML decodificadas a su carácter real.
        $text = html_entity_decode($d[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return mb_strlen($text);
    }
}
