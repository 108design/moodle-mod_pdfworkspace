<?php
/**
 * This file is part of Moodle - https://moodle.org/
 *
 * Moodle is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Moodle is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Moodle. If not, see <https://www.gnu.org/licenses/>.
 *
 * File documentation for classes/local/admin_branding.php.
 *
 * @package   mod_pdfworkspace
 * @copyright 2026 Andreas Giesen
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
// Copyright (C) 2026 Andreas Giesen. See the plugin's LICENSE or LICENSE.md.
namespace mod_pdfworkspace\local;

defined('MOODLE_INTERNAL') || die();

/** Decorative product identity on explicitly selected administration surfaces only. */
final class admin_branding {
    /** Native page paths and their existing system-level administration capabilities. */
    private const PAGES = [];
    /** Existing native settings sections; these are never customer routes. */
    private const SECTIONS = ['modsettingpdfworkspace'];
    /** Existing administration links, without changing their labels or destinations. */
    private const LINKS = ['/{admin}/settings.php?section=modsettingpdfworkspace' => 'moodle/site:config'];

    /** Give native external pages a product heading when Core supplied only the site name. */
    public static function prepare(\core\hook\output\before_http_headers $hook): void {
        global $CFG, $PAGE, $SITE;
        if (self::page_capability() !== null
                && ($PAGE->url->get_path() === (new \moodle_url('/' . $CFG->admin . '/settings.php'))->get_path()
                    || trim(strip_tags($PAGE->heading)) === trim(strip_tags($SITE->fullname)))) {
            $PAGE->set_heading(get_string('pluginname', 'mod_pdfworkspace'));
        }
    }

    public static function head(\core\hook\output\before_standard_head_html_generation $hook): void {
        $hook->add_html(self::html($hook->renderer));
    }

    /** Allowlist shared with this plugin's contextual administration help, if present. */
    public static function page_capability(): ?string {
        global $CFG, $PAGE;
        if (during_initial_install() || !isloggedin() || isguestuser()
                || (int)$PAGE->context->contextlevel !== CONTEXT_SYSTEM) {
            return null;
        }
        $path = $PAGE->url->get_path();
        $system = \context_system::instance();
        foreach (self::PAGES as $route => $capability) {
            if ($path === (new \moodle_url($route))->get_path() && has_capability($capability, $system)) {
                return $capability;
            }
        }
        if ($path === (new \moodle_url('/' . $CFG->admin . '/settings.php'))->get_path()
                && in_array((string)$PAGE->url->get_param('section'), self::SECTIONS, true)
                && has_capability('moodle/site:config', $system)) {
            return 'moodle/site:config';
        }
        return null;
    }

    /** Also used by the pre-hook fallback on supported older Moodle versions. */
    public static function html(\renderer_base $renderer): string {
        global $CFG, $PAGE;

        if (during_initial_install() || !isloggedin() || isguestuser()) {
            return '';
        }
        $path = $PAGE->url->get_path();
        $admin = '/' . $CFG->admin;
        $nativepath = static fn(string $value): string => (new \moodle_url($value))->get_path();
        $system = \context_system::instance();
        $css = '';
        $image = json_encode($renderer->image_url('adminbrand', 'mod_pdfworkspace')->out(false),
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        // An administrator looking at a customer or course page still sees no product branding.
        if (self::page_capability() !== null && $path !== $nativepath($admin . '/settings.php')) {
            $css .= self::title_css('#page-header h1', $image);
        } else if (self::page_capability() !== null) {
            // The product is the native H1; suppress only Core's now-redundant settings caption.
            $css .= self::title_css('#page-header h1', $image);
            $css .= '#adminsettings .settingsform > h2 { display: none; }' . "\n";
        }
        if ($path === $nativepath($admin . '/plugins.php')
                && has_capability('moodle/site:config', $system)) {
            // Do not replace pix/icon or monologo: those may also identify a learner-facing activity.
            $row = 'body#page-admin-plugins tr.name-mod_pdfworkspace .pluginname .displayname';
            $css .= $row . ' > img.icon { display: none; }' . "\n";
            $css .= self::icon_css($row . '::before', $image, '1em');
        }
        if ($path === $nativepath($admin . '/index.php')
                && (int)$PAGE->context->contextlevel === CONTEXT_SYSTEM
                && has_capability('moodle/site:config', $system)) {
            // Upgrade checks have different markup from the ordinary plugin overview.
            // Keep the activity's icon/monologo assets unchanged for course pages.
            $row = 'body#page-admin-index #plugins-check tr.name-mod_pdfworkspace td.displayname';
            $css .= $row . ' > img.pluginicon { display: none; }' . "\n";
            $css .= self::icon_css($row . ' > .pluginname::before', $image, '1em');
        }
        if ($path === $nativepath($admin . '/search.php')) {
            foreach (self::LINKS as $target => $capability) {
                if (!has_capability($capability, $system)) {
                    continue;
                }
                $target = str_replace('{admin}', $CFG->admin, $target);
                $link = json_encode((new \moodle_url($target))->out(false),
                    JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                $css .= self::icon_css('body#page-admin-search #region-main a[href=' . $link . ']::before',
                    $image, '1em');
            }
        }
        return $css === '' ? '' : \html_writer::tag('style', $css, ['id' => 'mod_pdfworkspace-admin-branding']);
    }

    private static function icon_css(string $selector, string $image, string $size): string {
        return $selector . ' { content: ""; display: inline-block; width: ' . $size . '; height: ' . $size
            . '; margin-inline-end: .35em; vertical-align: -.125em; background: url(' . $image
            . ') center / contain no-repeat; }' . "\n";
    }

    private static function title_css(string $selector, string $image): string {
        return self::icon_css($selector . '::before', $image, '1em') . <<<CSS
@media (max-width: 575.98px) {
    #page-header .d-flex:has(> .header-actions-container) { flex-wrap: wrap; row-gap: .5rem; }
    #page-header .d-flex:has(> .header-actions-container) > .me-auto { flex: 1 0 100%; }
    #page-header .header-actions-container { order: -1; flex: 0 0 100%; display: flex; justify-content: flex-end; }
}
CSS;
    }
}
