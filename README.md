# wp-theme-init

#### Version: 2.30.1

A common baseline of repeated functions, filters and actions used across our WordPress themes. This may not be much use if you're not working at [Ideas On Purpose](https://www.ideasonpurpose.com), but the code is here so the solutions themselves can be shared.

[![Packagist](https://badgen.net/packagist/v/ideasonpurpose/wp-theme-init)](https://packagist.org/packages/ideasonpurpose/wp-theme-init)
[![codecov](https://codecov.io/gh/ideasonpurpose/wp-theme-init/branch/master/graph/badge.svg)](https://codecov.io/gh/ideasonpurpose/wp-theme-init)
[![Coverage Status](https://coveralls.io/repos/github/ideasonpurpose/wp-theme-init/badge.svg)](https://coveralls.io/github/ideasonpurpose/wp-theme-init)
[![Maintainability](https://qlty.sh/gh/ideasonpurpose/projects/wp-theme-init/maintainability.svg)](https://qlty.sh/gh/ideasonpurpose/projects/wp-theme-init)
[![styled with prettier](https://img.shields.io/badge/styled_with-prettier-ff69b4.svg)](https://github.com/prettier/prettier)

### Some of what's included:

- **Webpack dependency manifest asset loading**<br>
  Uses the [Dependency Manifest Plugin](https://github.com/ideasonpurpose/docker-build/blob/master/lib/DependencyManifestPlugin.js) from [ideasonpurpose/docker-build](https://github.com/ideasonpurpose/docker-build).

  Scripts will be enqueued using the stylesheet "slug" combined with their entrypoint name.

  For example, if the theme directory was `ldco`, the following manifest entry would be enqueued as `ldco-main`

  ```json
  {
    "main": {
      "files": {
        "main.js": "/wp-content/themes/ldco/dist/main-b4216f6b.js"
      }
    }
  }
  ```

  Editor assets are enqueued using the [appropriate hooks](https://developer.wordpress.org/block-editor/how-to-guides/enqueueing-assets-in-the-editor/#editor-content-scripts-and-styles); [`enqueue_block_editor_assets`](https://developer.wordpress.org/reference/hooks/enqueue_block_editor_assets/) for scripts and [`enqueue_block_assets`](https://developer.wordpress.org/reference/hooks/enqueue_block_assets/) for styles.
  - All scripts are enqueued as ESM by adding the `type="module"` to included script tags.
  - Assets are enqueued with priority **500**.
  - Handles are built from `get_stylesheet()` and the entrypoint (e.g. `get_stylesheet() . '-main'`), **not** `ThemeInit::themeName()`. On staging and production, versioned theme folders include the version suffix in the handle (e.g. `iop-client-1_2_3-main`), so never hardcode `'iop-client-main'` in `wp_enqueue_style`, `wp_dequeue_style`, or `wp_add_inline_style`.

- **Miscellaneous Fixes and Cleanup**
  - Add an i18n-ready design credit to the WordPress dashboard.
  - "Howdy" is removed from the admin menu bar.
  - IOP's i18n library
  - Lots of junk is removed from wp_head. Many optimizations originally came from Roots.io's retired [Soil plugin](https://roots.io/plugins/soil/).
  - WordPress will attempt to trigger a webpack devServer reload from the `save_post` hook.
  - Override the [`DISALLOW_FILE_EDIT`](https://developer.wordpress.org/apis/wp-config-php/#disable-the-plugin-and-theme-file-editor) constant and block access to the [Theme File Editor](https://wordpress.org/documentation/article/appearance-theme-file-editor-screen/).

- **Block Editor**<br>
  Disable [third-party block suggestions](https://developer.wordpress.org/block-editor/reference-guides/filters/editor-filters/#block-directory) and [ remote block patterns](https://developer.wordpress.org/block-editor/reference-guides/filters/editor-filters/#block-patterns).

- **Theme Pattern Category**<br>
  Registers a Block Pattern category using the theme's name, labeled with the Site Title. Theme patterns can use it from their file headers, eg. `Categories: iop-client`.

  The theme's name is its directory without any version suffix, matching `name` in package.json. Get it with `ThemeInit::themeName()`; a versioned snapshot like `iop-client-1.2.3` returns `iop-client`.

- **Block Pattern Placeholder Images**<br>
  Block patterns can display shuffled placeholder images by using `/placeholder/{pool}` tokens for `url` and image `src`. Repeat a placeholder image by appending `?repeat` to the token; the next placeholder from the same pool will be a duplicate. (Required for Cover blocks).

  ```html
  <!-- wp:cover {"url":"/placeholder/cover?repeat"} -->
  <img src="/placeholder/cover" alt="" />
  ```

  Themes should include placeholder images in subfolders of `dist/images/_placeholder`. Each subfolder name will be used as a placeholder pool.

- **ShowIncludes**<br>
  A div showing all included theme files will be appended to the page when `WP_DEBUG` is true. To disable it, initialize the class with an array containing: `['showIncludes' => false]`

- **Template Audit**<br>
  Adds a Template column to Pages admin and a summary table to the Appearance menu showing which templates have been assigned to pages.

- **Record Users' Last Login time**<br>
  Users' last successful logins are recorded and added to the WordPress Admin User table.

- **Reset Metabox Order & Visibility**<br>
  Adds buttons to the bottom of user profiles which will reset all metabox order and visibility from user_meta.

- **Enable and limit WP_POST_REVISIONS**<br>
  Revisions are set to 6, this overrides any constants set in wp-config.php.

- **Global Comments Disable**<br>
  Comments and Trackbacks are completely disabled. To re-enable comments, initialize the ThemeInit class with an array containing: `['enableComments' => true]`

- **Remove jQuery Migrate**<br>
  jQuery Migrate is removed from the front end by default (admin screens keep it). To restore it, initialize the ThemeInit class with an array containing: `['jQueryMigrate' => true]`

- **Analytics**<br>
  `ThemeInit\Analytics` prints Google Analytics (`gtag`) and Cloudflare Web Analytics from `wp_head`. Instantiate it from the theme; `ThemeInit` does not start it. Snippets are omitted for logged-in users (an HTML comment is left in their place).

  `gtag` is one measurement ID or a list of them. The `gtag.js` script loads once, using the first ID, then each ID gets its own `gtag('config')` call. Pass several IDs to track several properties from one page. `cloudflare` is a single site token.

  When `WP_DEBUG` is true, the named `dev` argument is a complete config and replaces production. The two are never merged: a service left out of `dev` is off. `dev: []` and omitting `dev` both send nothing.

  ```php
  use IdeasOnPurpose\ThemeInit\Analytics;

  new Analytics(
      ['gtag' => ['G-AAA', 'G-BBB'], 'cloudflare' => 'token'],
      dev: ['gtag' => 'G-DEV'],
  );

  // one property, no dev config (nothing is sent while WP_DEBUG is on)
  new Analytics(['gtag' => 'G-AAA']);
  ```

  **Video tracking.** With `gtag`, a small inline script also tracks HTML5 `<video>` elements (including ones added later) and sends GA4 `video_start`, `video_progress` (10, 25, 50, 75 and 90%, once each) and `video_complete`. Params: `video_provider` (`self-hosted`), `video_url`, `video_title` (`title`, `aria-label`, `data-title`, else the filename), `video_duration`, `video_current_time`, `video_percent` and `video_autoplay`. Looping videos complete once, on the first loop, then stop reporting. In GA4, `video_provider`, `video_title` and `video_url` map to built-in video dimensions; register `video_percent`, `video_current_time`, `video_duration` and `video_autoplay` as event-scoped custom definitions to report on them. To turn it off:

  ```php
  add_filter('iop_analytics_video_tracking', '__return_false');
  ```

  **Migrating from [wp-google-analytics](https://github.com/ideasonpurpose/wp-google-analytics).** Replace `new GoogleAnalytics($id, $devId)` with `new Analytics(['gtag' => $id], dev: ['gtag' => $devId])`. A list of gtag IDs tracks several properties with one script load; it is no longer a Universal Analytics / GA4 bridge. Development no longer falls back to a second ID. With `WP_DEBUG` on, analytics stays off unless `dev` is configured.

- **Remove Stale Login Cookies**<br>
  Repeatedly spinning up local dev environments often bloats **localhost** cookies with stale `wordpress_logged_in` entries. Once these accumulate, the local server will eventually fail with a bad request and the error message _"Your browser sent a request that this server could not understand. Size of a request header field exceeds server limit."_ The cookie can be removed using the browser's dev tools, if the error is recognized -- but it often isn't. Instead, wp-theme-init removes stale login cookies from the `wp_login` hook, preventing the issue. This only runs on development environments when WP_DEBUG is set.

- **Media**<br>
  Several media related features will be enabled:
  - The JPEG Compression value can be set by defining a `JPEG_QUALITY` constant before invoking `ThemeInit()`. Numeric values will be clamped between 0-100 then passed to the [WordPress `jpeg_quality` filter](https://developer.wordpress.org/reference/hooks/jpeg_quality/). `JPEG_QUALITY` defaults to `82`.
  - A high-quality Lanczos scaling filter will be used for scaling images.
  - All image uploads will be re-compressed if their filesize can be reduced by at least 75%.

- **Search**<br>
  A few improvements to native WordPress search
  - Short-circuit search queries <2 characters long
  - Redirect query searches to `/search/`
  - Workaround leading-dot search failures

- **Nav Menu Branches**<br>
  Custom Menus often represent the real navigation hierarchy of a site, it's easy for authors to understand and build the tree they want. `IdeasOnPurpose\WP\NavMenu\Branch` is a stateless query API over that tree, offering a set of helper functions and a filter which lets `wp_nav_menu` to output a single branch.

  The set of static helper methods return an array of `WP_Post` menu item objects for a given theme location, in menu order:

  | Signature                         | Returns     | Notes                                                                               |
  | --------------------------------- | ----------- | ----------------------------------------------------------------------------------- |
  | `current($loc)`                   | `?WP_Post`  | First item flagged `current`                                                        |
  | `parent($loc)`                    | `?WP_Post`  | Parent of current                                                                   |
  | `ancestors($loc)`                 | `WP_Post[]` | Top-level down to parent of current                                                 |
  | `children($loc, $item = null)`    | `WP_Post[]` | Direct children of `$item` (object or ID), default current                          |
  | `siblings($loc)`                  | `WP_Post[]` | Items sharing current's parent, current included                                    |
  | `descendants($loc, $base = true)` | `WP_Post[]` | All depths under base, base excluded                                                |
  | `base($loc, $base = true)`        | `?WP_Post`  | `true`: current's top-level ancestor (or current); positive int: matching menu item |

  The `iop_branch_filter` argument to `wp_nav_menu` limits menu output and can be configured with these values.

  | Value                       | Renders                                                | Base item                                      |
  | --------------------------- | ------------------------------------------------------ | ---------------------------------------------- |
  | `true` / `'descendants'`    | Everything under the current item's top-level ancestor | Current item's top-level ancestor (or current) |
  | Positive menu item ID (int) | Everything under that item                             | The specified menu item                        |
  | `'children'`                | Direct children of the current item                    | Current item                                   |
  | `'siblings'`                | Current item and its siblings                          | Current item's immediate parent, if present    |

  Set `iop_branch_filter_include_base` to `true` to also include the corresponding base item. It defaults to `false` and has no effect when `iop_branch_filter` is disabled. This option only affects menu output; the `Branch` query helpers are unchanged.

  **Rules:**

  - Setting `iop_branch_filter` to `false` or `null`, or omitting it, leaves the menu unchanged
  - IDs must be positive integers (numeric strings and floats are not accepted)
  - The base item is excluded unless `iop_branch_filter_include_base` is enabled
  - An included base with no children can render by itself
  - Top-level `'siblings'` have no parent to include, so their output is unchanged
  - menu order and array keys are kept
  - Empty results return `[]`
  - Invalid selectors, IDs not in the menu, and undefined bases return `false` (no menu)
  - children whose parent was removed render as top-level items via the core walker.

  **Examples**

  ```php
  use IdeasOnPurpose\WP\NavMenu\Branch;

  // Section nav with a separate toggle button
  if ($root = Branch::base('menu-header-nav')) {
      printf('<button aria-controls="section-nav">%s</button>', esc_html($root->title));
      wp_nav_menu([
          'theme_location' => 'menu-header-nav',
          'container_id' => 'section-nav',
          'iop_branch_filter' => true,
      ]);
  }

  // Section nav including its root item and all descendants
  wp_nav_menu([
      'theme_location' => 'menu-header-nav',
      'iop_branch_filter' => true,
      'iop_branch_filter_include_base' => true,
  ]);

  // Siblings list above the footer
  wp_nav_menu(['theme_location' => 'menu-header-nav', 'iop_branch_filter' => 'siblings']);

  // Breadcrumbs
  foreach (Branch::ancestors('menu-header-nav') as $crumb) {
      printf('<a href="%s">%s</a> / ', esc_url($crumb->url), esc_html($crumb->title));
  }

  // A specific branch by menu item ID (see the menu-item-{ID} class)
  wp_nav_menu(['theme_location' => 'menu-header-nav', 'iop_branch_filter' => 123]);
  ```

- **Customize the WordPress Login Screen** (wp-login.php)<br>
  Customizes the WordPress login page by adding a client logo, byline, and footer. The logo can be a string or a callable function (e.g., using wp-svg-lib). All arguments are optional, but the first (`$siteLogo`) is required to display a logo.

  Instantiate the class like this:

  ```php
  $siteLogo = fn() => $SVG->siteLogo(300, 'auto');
  $byline = 'A WordPress site by <a href="https://www.ideasonpurpose.com">Ideas On Purpose</a>';
  $footer = fn() => sprintf(
      '<a href="https://www.ideasonpurpose.com">%s</a>',
      $SVG->siteLogo(32, 'auto')
  );

  new ThemeInit\Admin\CustomLoginScreen($siteLogo, $byline, $footer);

  // or with just the logo
  new ThemeInit\Admin\CustomLoginScreen($siteLogo);

  // or with no arguments (no logo will be shown)
  new ThemeInit\Admin\CustomLoginScreen();
  ```

Logo colors, margins and maximum size can be customized by setting any of these CSS properties in the **admin.css** scope:

```css

:root {
  --iop-login-logo-color: seagreen;
  --iop-login-footer-logo-color: slategray;
  --iop-login-footer-logo-hover: steelblue;

  --iop-login-logo-margin-top: 0;
  --iop-login-logo-margin-left: 10px;
  --iop-login-logo-margin-bottom: 0;
  --iop-login-logo-margin-right: 0;

  --iop-login-logo-max-width: 270px;
  --iop-login-logo-max-height: 125px;
}
```

Note that the **theme.json** `--wp--preset--` properties are not defined for the login page, so any values from that file will need to be manually duplicated.

## Plugins

- **ACF**  
  Exposes ACF fields on the REST API for all public post types.

- **Enable Media Replace**  
  Hides the upsell and remove-background features.

- **SEO Framework Tweaks**  
  Several tweaks to [The SEO Framework plugin](https://theseoframework.com/):
  - Hide the author's name
  - Move the metabox to the bottom of admin pages
  - Show the default image from the first post in archives

- **Two Factor**  
  Sets emailed token length to 6 characters. Optionally enforces email MFA for all admin users. Disables MFA for development environments by substituting the `Two_Factor_Dummy` Provider. The MFA email sender name is filterable via `iop_two_factor_email_from_name`:

Note that [wp-admin-separators](https://github.com/ideasonpurpose/wp-admin-separators) were moved into their own package.

## WordPress Integration

Dependency manifest processing is designed to work with the WordPress [Dependency Extraction Webpack Plugin](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-dependency-extraction-webpack-plugin/). This omits a subset of script libraries included with WordPress, and outputs a PHP snippet for each entry point which includes a dependency list for enqueuing scripts.

The set of WordPress scripts which will be omitted is listed [here](https://github.com/WordPress/gutenberg/tree/trunk/packages/dependency-extraction-webpack-plugin#webpack) and includes `jquery`, `lodash`, `moment`, `react` and `react-dom` as well as all scripts from the `@wordpress` namespace.

## Development

Run the PHPUnit test suite with: `npm run test`.

To work on this project while installed in another project, add `repositories` to your **composer.json** file, then work on the checked-out repository in vendors.

```json
  "repositories": [
    {
      "type": "git",
      "url": "https://github.com/ideasonpurpose/wp-theme-init"
    }
  ]
```

<!-- START IOP CREDIT BLURB 2026-07-->

## &nbsp;

#### Brought to you by IOP

| <a href="https://www.ideasonpurpose.com"><img src="https://raw.githubusercontent.com/ideasonpurpose/ideasonpurpose/master/iop-logo-white-on-black-88px.png" width="44" height="44" align="top" alt="IOP Logo"></a> <br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; | This project is actively developed and used in production at <a href="https://www.ideasonpurpose.com">Ideas On Purpose</a>. <br>&nbsp; |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |

<!-- END IOP CREDIT BLURB -->
