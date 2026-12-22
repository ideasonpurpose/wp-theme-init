<?php

declare(strict_types=1);

namespace IdeasOnPurpose\ThemeInit\Extras;

use IdeasOnPurpose\WP\Test;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

Test\Stubs::init();

require_once __DIR__ . '/Fixtures/WP_REST_Response.php';

if (!function_exists(__NAMESPACE__ . '\get_theme_file_path')) {
    function get_theme_file_path($file = '')
    {
        return get_template_directory() . '/' . ltrim($file, '/');
    }
}

if (!function_exists(__NAMESPACE__ . '\get_theme_file_uri')) {
    function get_theme_file_uri($file = '')
    {
        return get_template_directory_uri() . '/' . ltrim($file, '/');
    }
}

if (!function_exists(__NAMESPACE__ . '\wp_make_link_relative')) {
    function wp_make_link_relative($url)
    {
        return preg_replace('|^(https?:)?//[^/]+(/?.*)|i', '$2', $url);
    }
}

#[CoversClass(\IdeasOnPurpose\ThemeInit\Extras\BlockPatternPlaceholderImages::class)]
final class BlockPatternPlaceholderImagesTest extends TestCase
{
    private string $tmpDir;
    private const FALLBACK_IMAGE = '/wp-admin/images/mask.png';

    protected function setUp(): void
    {
        $this->resetPlaceholders();

        $this->tmpDir = sys_get_temp_dir() . '/iop-placeholders-' . uniqid();
        mkdir($this->tmpDir . '/dist/images/_placeholder/cover', 0777, true);
        mkdir($this->tmpDir . '/dist/images/_placeholder/Hero/nested.jpg', 0777, true);
        mkdir($this->tmpDir . '/dist/images/_placeholder/empty', 0777, true);

        touch($this->tmpDir . '/dist/images/_placeholder/cover/one.jpg');
        touch($this->tmpDir . '/dist/images/_placeholder/cover/two.JPEG');
        touch($this->tmpDir . '/dist/images/_placeholder/cover/three.webp');
        touch($this->tmpDir . '/dist/images/_placeholder/cover/four.AVIF');
        touch($this->tmpDir . '/dist/images/_placeholder/Hero/banner.Png');
        touch($this->tmpDir . '/dist/images/_placeholder/Hero/ignore.txt');

        global $site_url, $template_directory, $template_directory_uri;
        $site_url = 'https://example.com/wp-admin';
        $template_directory = $this->tmpDir;
        $template_directory_uri = 'https://example.com/wp-content/themes/test';
    }

    protected function tearDown(): void
    {
        $this->resetPlaceholders();

        global $site_url, $template_directory, $template_directory_uri;
        $site_url = null;
        $template_directory = null;
        $template_directory_uri = null;

        $this->removeDir($this->tmpDir);
    }

    private function resetPlaceholders(): void
    {
        $prop = new \ReflectionProperty(BlockPatternPlaceholderImages::class, 'placeholders');
        $prop->setValue(null, null);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }

    private function makeRequest(string $method, string $route): \WP_REST_Request
    {
        return new class ($method, $route) extends \WP_REST_Request {
            public function __construct(
                private string $reqMethod,
                private string $reqRoute,
            ) {
                parent::__construct();
            }

            public function get_method(): string
            {
                return $this->reqMethod;
            }

            public function get_route(): string
            {
                return $this->reqRoute;
            }
        };
    }

    public function testConstructorRegistersFilter(): void
    {
        global $filters;
        $filters = [];

        new BlockPatternPlaceholderImages();

        $this->assertContains(['rest_post_dispatch', 'inject_placeholder_images'], all_added_filters());
    }

    public function testGetPlaceholderImagesLoadsPoolsAndFiltersExtensions(): void
    {
        $instance = new BlockPatternPlaceholderImages();
        $images = $instance->get_placeholder_images();

        $this->assertArrayHasKey('cover', $images);
        $this->assertArrayHasKey('hero', $images);
        $this->assertArrayHasKey('empty', $images);
        $this->assertSame([], $images['empty']);
        $this->assertEqualsCanonicalizing(
            [
                '/wp-content/themes/test/dist/images/_placeholder/cover/one.jpg',
                '/wp-content/themes/test/dist/images/_placeholder/cover/two.JPEG',
                '/wp-content/themes/test/dist/images/_placeholder/cover/three.webp',
                '/wp-content/themes/test/dist/images/_placeholder/cover/four.AVIF',
            ],
            $images['cover'],
        );
        // Preserves original directory case in URI while indexing pool key lowercase
        $this->assertSame(
            ['/wp-content/themes/test/dist/images/_placeholder/Hero/banner.Png'],
            $images['hero'],
        );
    }

    public function testImageRotatesRepeatsAndMatchesCaseInsensitively(): void
    {
        $first = BlockPatternPlaceholderImages::image('cover');
        $second = BlockPatternPlaceholderImages::image('COVER');
        $third = BlockPatternPlaceholderImages::image('Cover');
        $fourth = BlockPatternPlaceholderImages::image('cover');
        $fifth = BlockPatternPlaceholderImages::image('cover');

        $this->assertCount(4, array_unique([$first, $second, $third, $fourth]));
        $this->assertSame($first, $fifth);

        $repeated = BlockPatternPlaceholderImages::image('cover', true);
        $afterRepeat = BlockPatternPlaceholderImages::image('cover');
        $this->assertSame($repeated, $afterRepeat);

        $this->assertSame(
            '/wp-content/themes/test/dist/images/_placeholder/Hero/banner.Png',
            BlockPatternPlaceholderImages::image('hero'),
        );
    }

    public function testImageFallbackForEmptyOrUnknownPool(): void
    {
        $this->assertSame(self::FALLBACK_IMAGE, BlockPatternPlaceholderImages::image('empty'));
        $this->assertSame(self::FALLBACK_IMAGE, BlockPatternPlaceholderImages::image('nonexistent'));
    }

    public function testInjectPlaceholderImagesIgnoresNonMatchingResponses(): void
    {
        $instance = new BlockPatternPlaceholderImages();
        $validRequest = $this->makeRequest('GET', '/wp/v2/block-patterns/patterns');

        // Non-WP_REST_Response
        $raw = ['not' => 'a response'];
        $this->assertSame($raw, $instance->inject_placeholder_images($raw, null, $validRequest));

        // Non-GET method
        $postRequest = $this->makeRequest('POST', '/wp/v2/block-patterns/patterns');
        $response = new \WP_REST_Response([['content' => '<img src="/placeholder/cover" />']]);
        $instance->inject_placeholder_images($response, null, $postRequest);
        $this->assertSame('<img src="/placeholder/cover" />', $response->get_data()[0]['content']);

        // Different route
        $otherRoute = $this->makeRequest('GET', '/wp/v2/posts');
        $instance->inject_placeholder_images($response, null, $otherRoute);
        $this->assertSame('<img src="/placeholder/cover" />', $response->get_data()[0]['content']);

        // Empty array data
        $emptyResponse = new \WP_REST_Response([]);
        $this->assertSame($emptyResponse, $instance->inject_placeholder_images($emptyResponse, null, $validRequest));

        // Non-array data
        $stringResponse = new \WP_REST_Response('not-an-array');
        $this->assertSame($stringResponse, $instance->inject_placeholder_images($stringResponse, null, $validRequest));
    }

    public function testInjectPlaceholderImagesReplacesMarkupAndLeavesProseAndCommentsAlone(): void
    {
        $instance = new BlockPatternPlaceholderImages();
        $request = $this->makeRequest('GET', '/wp/v2/block-patterns/patterns');

        $plainPattern = '<!-- wp:paragraph --><p>No placeholders here</p><!-- /wp:paragraph -->';
        $patternWithTokens =
            '<!-- wp:group {"align":"full"} -->' .
            '<!-- regular comment with /placeholder/cover -->' .
            '<!-- wp:cover {"note":"has \"url\":\"/placeholder/cover\"","url":"/placeholder/Cover?repeat"} -->' .
            '<img alt="src=&quot;/placeholder/cover&quot;" data-src="/placeholder/cover" src="/placeholder/cover" />' .
            "<img SRC='/placeholder/COVER' />" .
            '<img src="/placeholder/HERO" />' .
            '<img src="/placeholder/unknown" />' .
            '<p>Prose with src="/placeholder/cover" stays untouched</p>' .
            '<!-- /wp:cover -->' .
            '<!-- /wp:group -->';

        $response = new \WP_REST_Response([
            'not-an-array',
            ['title' => 'missing content'],
            ['content' => 123],
            ['content' => $plainPattern],
            ['content' => $patternWithTokens],
        ]);

        $result = $instance->inject_placeholder_images($response, null, $request);
        $data = $result->get_data();

        $this->assertSame('not-an-array', $data[0]);
        $this->assertSame(['title' => 'missing content'], $data[1]);
        $this->assertSame(['content' => 123], $data[2]);
        $this->assertSame($plainPattern, $data[3]['content']);

        $content = $data[4]['content'];

        // Unrelated comments, prose, and non-src attributes are untouched
        $this->assertStringContainsString('<!-- regular comment with /placeholder/cover -->', $content);
        $this->assertStringContainsString('"note":"has \"url\":\"/placeholder/cover\""', $content);
        $this->assertStringContainsString('data-src="/placeholder/cover"', $content);
        $this->assertStringContainsString('<p>Prose with src="/placeholder/cover" stays untouched</p>', $content);

        // Cover pool tokens rotated with ?repeat preserving the first image
        preg_match_all(
            '~(/wp-content/themes/test/dist/images/_placeholder/cover/(?:one\.jpg|two\.JPEG|three\.webp|four\.AVIF))~',
            $content,
            $matches,
        );
        $this->assertCount(3, $matches[1]);
        $this->assertSame($matches[1][0], $matches[1][1], '?repeat should keep the same image for the next token');
        $this->assertNotSame($matches[1][1], $matches[1][2], 'subsequent token should rotate to the next image');

        // Case-insensitive pool match preserves directory case in URI
        $this->assertStringContainsString(
            'src="/wp-content/themes/test/dist/images/_placeholder/Hero/banner.Png"',
            $content,
        );

        // Unknown pool gets root-relative mask fallback
        $this->assertStringContainsString('src="' . self::FALLBACK_IMAGE . '"', $content);
    }
}
