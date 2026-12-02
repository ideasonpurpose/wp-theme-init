<?php

namespace IdeasOnPurpose\ThemeInit\Extras;

/**
 * Replaces /placeholder/{pool} tokens in block patterns with rotating images.
 *
 * Instantiate from functions.php:
 *
 *      new BlockPatternPlaceholderImages();
 *
 * On GET /wp/v2/block-patterns/patterns, replaces tokens with rotating images
 * from named pools so each pattern instance can show different images.
 *
 * Processed images live in dist/images/_placeholder/{pool}/.
 * Each named {pool} folder maps to a matching url: /placeholder/cover
 *
 * Use a token as the whole value of a quoted HTML `src` attribute or a block's JSON `url`:
 *
 *      src="/placeholder/{pool}"
 *
 * Note: Cover blocks must use the same image for `url` and their
 * inner `<img src>` element. Appending `?repeat` to the first token
 * will preserve order so the next token request returns the same image.
 *
 *      <!-- wp:cover {"url":"/placeholder/cover?repeat"} -->
 *      // then later:
 *      <img src="/placeholder/cover">
 *
 * Empty or unknown pools will return WordPress's wp-admin/images/mask.png.
 */
class BlockPatternPlaceholderImages
{
    private static ?array $placeholders = null;
    private static $placeholder_dir = '/dist/images/_placeholder';

    public function __construct()
    {
        add_filter('rest_post_dispatch', [$this, 'inject_placeholder_images'], 10, 3);
    }

    /**
     * Load placeholder image URIs from the filesystem into the static pool.
     */
    private static function loadFromDir(): void
    {
        if (self::$placeholders !== null) {
            return;
        }
        $dir = get_theme_file_path(self::$placeholder_dir);
        $pools = glob(rtrim($dir, '/') . '/*', GLOB_ONLYDIR) ?: [];
        self::$placeholders = [];
        foreach ($pools as $pool) {
            $dirName = basename($pool);
            $key = strtolower($dirName);
            $paths = array_filter(
                glob($pool . '/*') ?: [],
                fn($path) => is_file($path) && preg_match('/\.(jpe?g|png)$/i', $path),
            );
            self::$placeholders[$key] = array_map(
                fn($path) => wp_make_link_relative(get_theme_file_uri(
                    self::$placeholder_dir . '/' . $dirName . '/' . basename($path),
                )),
                $paths,
            );
            shuffle(self::$placeholders[$key]);
        }
    }

    /**
     * Get placeholder images from the theme's placeholder directory.
     *
     * @return array<string, string[]> Associative array of pool names to lists of root-relative placeholder image paths.
     */
    public function get_placeholder_images()
    {
        self::loadFromDir();
        return self::$placeholders;
    }

    /**
     * Return a single placeholder image URI from a pool, rotating the queue.
     *
     * Pool images are shuffled on first use per request, then cycled
     * (shift + push) on each call so repeated calls diversify.
     *
     * @param string $pool Pool name (subdirectory under _placeholder).
     * @param bool $repeat Put the selected image back at the front of the queue.
     * @return string Root-relative theme image path, or the WordPress mask image URL for empty/unknown pools.
     */
    public static function image(string $pool, bool $repeat = false): string
    {
        self::loadFromDir();
        $pool = strtolower($pool);
        if (empty(self::$placeholders[$pool])) {
            return wp_make_link_relative(admin_url('images/mask.png')); // use wp-admin's mask.png as a fallback for empty pools
        }
        $uri = array_shift(self::$placeholders[$pool]);
        if ($repeat) {
            array_unshift(self::$placeholders[$pool], $uri);
        } else {
            self::$placeholders[$pool][] = $uri;
        }
        return $uri;
    }

    private static function replacePlaceholderImages(string $content): string
    {
        if (!str_contains($content, '/placeholder/')) {
            return $content;
        }

        // Match complete tags and comments so attribute-like prose is left alone.
        $markup = <<<'REGEX'
            ~(?<block><!--\s+wp:[\w/-]+\s+\{.*?-->)|<!--.*?-->|(?<tag><[a-zA-Z][\w:-]*(?:[^<>"']++|"[^"]*"|'[^']*')*>)~s
            REGEX;

        return preg_replace_callback(
            $markup,
            static function ($match) {
                if (!str_contains($match[0], '/placeholder/')) {
                    return $match[0];
                }

                // Skip other quoted values, which can themselves contain attribute-like text.
                if (!empty($match['block'])) {
                    $pattern = <<<'REGEX'
                        ~([,{]\s*"url"\s*:\s*("))/placeholder/([a-zA-Z0-9_-]+)(\?repeat)?\2|"(?:[^"\\]++|\\.)*"(*SKIP)(*F)~s
                        REGEX;
                } elseif (!empty($match['tag'])) {
                    $pattern = <<<'REGEX'
                        ~(\s(?i:src)\s*=\s*(["']))/placeholder/([a-zA-Z0-9_-]+)(\?repeat)?\2|(?:"[^"]*"|'[^']*')(*SKIP)(*F)~
                        REGEX;
                } else {
                    return $match[0];
                }

                return (
                    preg_replace_callback(
                        $pattern,
                        static fn($m) => $m[1] . self::image($m[3], !empty($m[4])) . $m[2],
                        $match[0],
                    ) ?? $match[0]
                );
            },
            $content,
        ) ?? $content;
    }

    public function inject_placeholder_images($response, $server, $request)
    {
        if (!$response instanceof \WP_REST_Response) {
            return $response;
        }
        if ($request->get_method() !== 'GET') {
            return $response;
        }
        if ($request->get_route() !== '/wp/v2/block-patterns/patterns') {
            return $response;
        }

        $data = $response->get_data();

        if (!is_array($data) || empty($data)) {
            return $response;
        }

        foreach ($data as &$pattern) {
            if (
                !is_array($pattern) ||
                !isset($pattern['content']) ||
                !is_string($pattern['content'])
            ) {
                continue;
            }

            $pattern['content'] = self::replacePlaceholderImages($pattern['content']);
        }
        unset($pattern);
        $response->set_data($data);
        return $response;
    }
}
