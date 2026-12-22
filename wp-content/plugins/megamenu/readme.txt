=== Max Mega Menu ===
Contributors: megamenu
Tags: menu, responsive menu, mega menu, navigation, mobile menu
Requires at least: 6.2
Tested up to: 7.1
Stable tag: 3.10.11
Requires PHP: 7.4
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

An easy to use mega menu plugin. Written the WordPress way.

== Description ==

Max Mega Menu is a complete menu management plugin for WordPress, built for the block editor, page builders and classic themes.

Create new menus from scratch or enhance your existing ones. With Max Mega Menu you can add WordPress widgets, blocks or custom HTML to your sub menus, style everything with the built in theme editor, and fine tune behaviour with powerful settings.

Place menus via a block, page builder element (Bricks, Breakdance, Divi & Elementor), shortcode, widget or `wp_nav_menu`. The result is a light weight, user friendly, accessible and touch ready mega menu with just a few clicks.

Documentation & Demo: [https://www.megamenu.com](https://www.megamenu.com)

###Mobile

* Native touch event support
* Built-in off-canvas mobile menu option
* Set your own responsive breakpoint
* For items with sub-menus, control what happens on first and second tap - open/close or open/follow link
* Option to hide sub-menus on mobile
* Customisable mobile toggle bar - adjust elements to match your site design

###Features

* Extends the native WordPress menu system
* Restores the Appearance > Menus screen in full site editing themes
* Supports multiple menu locations, each with its own configuration
* Fully customise menu styling with the built in theme editor
* Google Font support via integration with the WordPress 7.0 Font Library
* Organise sub-menu content into rows and columns with the grid layout builder
* Display any WordPress widget or Block Pattern in your menu
* Traditional Flyout or Mega Menu sub-menu styles
* Hover, hover intent, or click to open sub-menus
* Sub-menu transitions: fade, fade up, slide up, or slide
* Add icons to menu items
* Per item options: hide text, disable link, hide on mobile and more
* Align items to the left or right of the menu bar
* Align sub-menus to the left or right of their parent item
* Off-canvas (slide in from left or right) or standard dropdown mobile menu
* Place your menu via block, widget, shortcode, or automatic integration
* Native modules for Bricks, Breakdance, Divi & Elementor

###Accessibility

* Keyboard Navigation built in
* `TAB` activates keyboard navigation and navigates through the menu on both desktop and mobile
* `ENTER` or `SPACE` on a sub menu arrow indicator shows/hides the sub menu
* `ESC` closes all open sub menus

Max Mega Menu is developed with a focus on code quality, performance and usability.

* No `!important`, inline or block CSS - menu locations are styled via a single static CSS file
* Less than 2kb of JavaScript (gzipped)
* Responsive, touch and retina ready
* Keyboard navigation supported
* Tested across all modern desktop and mobile browsers
* Low memory footprint
* Supports all core `nav_menu_*` filters (prefix with `mega_`)
* In-depth documentation included
* Basic support included with the free version

####Pro Features:

> * Sliding Panels Mobile Menu
> * Tabbed Mega Menus
> * Sticky Menu
> * Vertical & Accordion Menus
> * Font Awesome & Custom Icons
> * Custom Item Styling
> * Menu Logo
> * Search Box
> * WooCommerce & EDD support
> * Roles & Restrictions
> * Extended mobile toggle blocks
> * Automatic updates
> * Priority Support
>
> Find out more: [https://www.megamenu.com/upgrade/](https://www.megamenu.com/upgrade/)

== Frequently Asked Questions ==

= Where do I start? =
[https://www.megamenu.com/documentation/installation/](https://www.megamenu.com/documentation/installation/)

= It’s not working at all =
[https://www.megamenu.com/documentation/not-working-at-all/](https://www.megamenu.com/documentation/not-working-at-all/)

= It works but somethings not right =
[https://www.megamenu.com/documentation/it-works-but-somethings-not-right/](https://www.megamenu.com/documentation/it-works-but-somethings-not-right/)

= The mobile menu is visible but nothing happens when I click it =
[https://www.megamenu.com/documentation/the-mobile-menu-is-visible-but-nothing-happens-when-i-click-it/](https://www.megamenu.com/documentation/the-mobile-menu-is-visible-but-nothing-happens-when-i-click-it/)

= The mobile menu is completely hidden =
[https://www.megamenu.com/documentation/the-mobile-menu-is-completely-hidden/](https://www.megamenu.com/documentation/the-mobile-menu-is-completely-hidden/)

= I see two mobile toggle buttons =
[https://www.megamenu.com/documentation/i-see-two-mobile-toggle-buttons/](https://www.megamenu.com/documentation/i-see-two-mobile-toggle-buttons/)

= A blank screen appears when I click the blue ‘Mega Menu’ button =
[https://www.megamenu.com/documentation/blank-screen-when-clicking-blue-mega-menu/](https://www.megamenu.com/documentation/blank-screen-when-clicking-blue-mega-menu/)

= Changes I make in the Theme Editor aren’t being applied to the menu =
[https://www.megamenu.com/documentation/theme-editor-not-working/](https://www.megamenu.com/documentation/theme-editor-not-working/)

== Installation ==

1. Go to the Plugins Menu in WordPress
1. Search for "Max Mega Menu"
1. Click "Install"

https://www.megamenu.com/documentation/installation/

== Screenshots ==

See https://www.megamenu.com for more screenshots

1. New menu changes
2. Drag and Drop widget editor for each menu item
3. Front end: Mega Menu
4. Front end: Flyout Menu
5. Back end: Use the theme editor to change the appearance of your menus

== Changelog ==

= 3.11 =

* New: `megamenu_enqueue_dashicons` filter. Return false to stop Dashicons being loaded on the front end when your menus do not use them (the Dashicons tab remains available in the icon pickers)
* Change: New menu themes now use Flex CSS and default to SVG arrows and an SVG close icon, and new Menu Toggle blocks default to SVG hamburger and close icons, so they do not require the Dashicons font. Existing themes are unchanged
* Change: New installations (3.11 onwards) - the Default menu theme uses Flex CSS, SVG arrows and an SVG close icon. Existing installations keep their current Default theme settings
* Change: Flex CSS is no longer marked as testing only, and the option is now shown in the theme editor on all installations (previously hidden on sites first installed before 3.6)
* Fix: PHP fatal error "strlen(): Argument #1 ($string) must be of type string, array given" in 3.10.11 when a theme or plugin registers a menu location with a non-string name
* Fix: Mobile toggle icon displayed below the toggle text in themes that style button::before / button::after (e.g. Varia based WordPress.com themes such as Barnsbury)
* Fix: Accessibility - accordion menus (Pro): an expanded sub menu collapsed when its parent item received keyboard focus

= 3.10.11 =

* Security: Fix a cross site scripting (XSS) vulnerability. The "Mobile Force Width" and "Panel Width" selectors were read from the menu's data attributes and passed to jQuery, which could create HTML elements from them. They are now only ever used to look up existing elements on the page
* Fix: Menu locations registered with capital letters (e.g. "MegaMenu") showed "Could not load location settings" when opening their settings, and did not render in the Bricks, Breakdance and Divi Max Mega Menu elements
* Fix: Mega menu grid - reducing a row's columns below the width of a column inside it caused the column to overflow the sub menu on the front end. Columns are now limited to the width of their row
* Fix: Mega menu grid - reducing a row's columns now shrinks any column that is wider than the row, and a column can no longer be expanded beyond the row's width
* Fix: Mega menu grid - columns that do not fit onto a single line now wrap onto the next line in the menu item settings, matching the front end
* Fix: Mega menu grid - "Hide on desktop" had no effect on a column unless "Hide on mobile" had also been saved for that column
* Fix: Accessibility - the off canvas mobile menu (role="dialog") had no accessible name. It is now labelled with the menu location's name

= 3.10.10 =

* Fix: Menu item settings - HTML typed into a code editor (e.g. Max Mega Menu Pro's HTML replacement) was not saved by the footer Save button, which also stayed disabled while typing
* Fix: Saving a tab in the menu item settings no longer strips backslashes from the item's other saved settings (e.g. an HTML replacement)

= 3.10.9 =

* Improvement: Updated plugin icon in the admin menu and on the settings pages
* Improvement: WordPress 7.2 - use an outlined admin menu icon, and icons from the WordPress icon library throughout the plugin's admin screens, to match the new WordPress admin icons
* Improvement: Menu item settings - a single Save button in a footer bar at the bottom of the dialog saves every tab, showing "Saving…" and then "Saved"
* Improvement: Menu location block - support wide and full width alignment
* Fix: Items within a mega menu with "Disable Link" enabled no longer show hover styling or a pointer cursor, as clicking them does nothing. Disabled items that open a tab or collapse their children keep the hover styling and pointer cursor
* Fix: Mega menu grid - an item dragged into another column was placed below that column's "+" (add widget) button
* Fix: Menu item icon position "Top" and "Right" had no effect when the "Use Flex CSS" theme option was enabled
* Fix: Flex CSS - right aligned menu items lost their alignment when the first right aligned item was set to "Hide item on desktop"
* Fix: Sticky menu - when "Panel Width (Outer)" was set to a selector (e.g. ".container") and the sticky "Expand Background" option was enabled, mega menu panels lined up with the left edge of the browser window once the menu became stuck, instead of with the selected element

= 3.10.8 =

* Improvement: Serve minified frontend JS (maxmegamenu.min.js) for a smaller page-load footprint
* Fix: Reactivate save buttons when toggle bar blocks are dragged/reordered
* Fix: HTML mobile toggle block was stripping all HTML tags on save
* Fix: Guard nav_menu_locations cache invalidation to genuine save contexts

= 3.10.7 =

* Fix: Material Symbols icon picker: load font-face styles in wp-admin
* Fix: WPML compatibility - menu item depth detection could fail on PHP 8 when a synced translation's parent ID was missing, breaking Mega Menu grid layouts for affected items
* Fix: Menu item modal - lower z-index so third-party builders opened from within it (e.g. SiteOrigin Page Builder's "Layout Builder" widget) render above it instead of hidden underneath
* Fix: Theme editor - saving could submit stale/empty content for CodeMirror-backed fields (e.g. Pro's toggle bar HTML block) if saved before the field's own change handler had run

= 3.10.6 =

* Improvement: Divi integration - set `overflow: visible;` on header row when Max Mega Menu is present within
* Improvement: Divi integration - remove unnecessary file include
* Improvement: Add filters to allow Pro users to choose Font Awesome icons in icon pickers
* Improvement: Add debug option to show full menu scss
* Fix: Gentle refactor of maxmegamenu.js, fix tab key navigation for sliding panels mobile menu

= 3.10.5 =

* Fix: Fatal error with Divi 5 in some shared environments
* Fix: Close icon not appearing on mobile menu
* New: Breakdance native module - add a Max Mega Menu Location module to your page layout via the Breakdance Builder

= 3.10.4 =

* Fix: Standard Menu Toggle not working when text is hidden and menu CSS has not been updated/regenerated since v3.5 (clearing the menu CSS Cache will also fix this issue)
* Improvement: Re-enable location Save button when switching from Preview to Settings
* Improvement: Color picker - If the alpha is at 0%, picking a new color automatically resets the alpha to 100%
* Improvement: Icon picker - clicking a selected icon will deselect it

= 3.10.3 =

* Fix: Restore 3.9.2.1 prefix logic: fall back to global setting before per-location

= 3.10.2 =

* Fix: Restore 3.9.2.1 descriptions logic: fall back to global setting before per-location

= 3.10.1 =

* Fix: Fix fatal error in preview when location is not registered, Remove stale static cache from Mega_Menu_Location::get_all()
* Fix: Descriptions defaulting to disabled after update from 3.9.2.1, if location settings has not previously been saved

= 3.10 =

* New: Divi 5 native module - add a Max Mega Menu Location module to your page layout via the Divi Theme Builder
* New: Bricks Builder native element - add a Max Mega Menu Location element to your header template via the Bricks Template editor
* New: Material Symbols icon support - install the Material Symbols font via the WordPress Font Library (WordPress 7+) to use it as an icon source for menu items, sub menu arrow indicators, close buttons, and mobile toggle buttons
* New: SVG icons - choose from a built-in set of SVG chevrons, carets, arrows, hamburgers, and close icons for sub menu arrow indicators, close buttons, and mobile toggle buttons (no icon font required)
* New (Admin): Location settings dialog - switch between Settings and Preview within the same window using the new mode toggle
* New (Admin): "Scroll down" indicator button in the location settings dialog for browsers with hidden scrollbars
* New (Admin): "Bricks" and "Divi" display option rows added to the Location Settings dialog when the respective builder is active
* New (Admin): "Clean Up Menu Item Classes" option in the Advanced tab of the Location Settings dialog - removes WordPress default type, object, ID, and legacy page classes from menu items
* New (Theme Editor): "Menu Font Family" setting - apply any font installed via the WordPress Font Library (WordPress 7+) to the entire menu, bringing Google Fonts support into the base plugin without requiring Pro
* Fix (Block Editor): Update `maxmegamenu/location` block to API version 3, removing the "Block with API version 2 or lower is deprecated" warning in WordPress 6.9+
* Fix (Block Editor): Enqueue menu stylesheet via `enqueue_block_assets` so it loads correctly inside the Gutenberg iframe editor, removing the "megamenu-css was added to the iframe incorrectly" warning and associated console errors in WordPress 6.9+
* Improvement (Admin): CSS compatibility fixes for the Desktop Mode plugin
* Improvement (CSS): Experimental Flex CSS layout mode updated and optimised - now outputs under 600 lines of CSS per menu location. The main change is replacing the large CSS reset block with `all: revert`. Note: if you use this option, any custom CSS targeting menu elements must use a selector with equal or greater specificity to the plugin's own selectors, otherwise `all: revert` will override it
* Improvement (CSS): SVG arrow icons rendered via CSS `mask-image` data URI - no icon font required for arrow indicators when an SVG icon set is selected
* Improvement (Polylang): Location cards now show the assigned menu for each language inline (e.g. [en] Main Menu · [fr] Mon Menu · [de] Not assigned)
* Improvement (Polylang): Appearance > Menus meta box no longer shows duplicate location cards for Polylang language fork slugs - one card per theme location
* Improvement (Polylang): Default language name suffix removed from location card labels
* Improvement (Polylang): Location Preview renders the menu in the correct Polylang language
* Improvement (WPML): Location cards now show the assigned menu for each language inline (e.g. [en] Main Menu · [fr] Mon Menu)
* Improvement (CSS): megamenu.scss now uses flex styling for span.mega-indicator, to allow correct centering of SVG icons

= 3.9.2.1 =

* Fix: Editing widgets in Mega Menu - Standard Layout

= 3.9.2 =

* Reorganise the Menu Location settings tabs (split into Desktop / Mobile settings)
* Remove the Location Description setting from the Menu Locations dialog, instead make the title directly editable on the Mega Menu > Menu Locations page
* Fix: Ensure menu location checkbox settings can be disabled

= 3.9.1 =

* Fixed regression making it impossible to add Pro toggle blocks to toggle bar designer

= 3.9 =

This release aims to modernise and simplify all areas of the admin interface.

* Admin related code refactored and hardened
* Menu Locations are now shown as 'cards' and their appearance is now standardised across the plugin
* Rename the "Sandbox" functionality to "Preview", expand its functionality and make it more prominent
* Remove legacy code and scripts, fix all jQuery migrate issues

= 3.8.1 =

* Accessibility fix: Ensure IDs are applied to all necessary sub menus
* Accessibility fix: Remove unnecessary instances of tabindex attribute

= 3.8 =

* Fix: PHP warning
* Accessibility Improvement: Add aria-controls attribute to menu items with sub menus
* Accessibility Improvement: Ensure any open sub menus are closed when the next top level menu item is tabbed to
* Accessibility Improvement: Add aria-controls and aria-haspopup attributes to mobile toggle block
* Accessibility Improvement: Apply focus to first item in mobile sub menu when opened
* Accessibility Improvement: Trap focus within off canvas mobile menu when using keyboard navigation
* Accessibility Improvement: Allow escape key to be used on the mobile close button to close menu
* Accessibility Improvement: Restore focus to menu toggle block when closing mobile menu
* Accessibility Improvement: Add aria-controls attribute to mobile menu close button
* Accessibility Improvement: Add role, aria-modal and aria-hidden attributes to off canvas mobile menu
* Improvement: Refactor Mobile Toggle (Standard) CSS to use flex styling

= 3.7 =

* Fix: CSS compilation error on WordPress.com accounts / JetPack conflict
* Improve browser compatibility for flex right aligned items
* Show warnings in console when non-existent elements have been used for dynamic widths
* Update packages and rebuild Max Mega Menu block, set apiVersion to 3
* Use background-color instead of background in CSS
* Use calc to set column widths in sub menus

= 3.6.2 =

* Accessibility Fix: Windows Narrator ignores "Enter" keypress, preventing tab navigation working reliably
* Fix: CSS generation fails when outdated versions of MMM Pro are installed (<= 2.3.1)
* Fix: PHP notice
* Change: Add css_type SCSS variable
* Fix: Colorpicker z-index

= 3.6.1 =

* Fix: PHP Error when percentage sign used in HTML block in menu toggle bar

= 3.6 =

* New: Experimental 'Use Flex CSS' option added to theme editor for new installations of MMM (will become available to existing installations in future versions)
* New: Color picker in theme editor updated to allow CSS variables to be entered
* New: Allow 'wv' units to be used to define sub menu width (e.g. 100vw will make the sub menu full browser width)
* Update: Reusable block widget renamed to Pattern widget (use this to show saved Block Patterns within your sub menus)
* Fix: Double blue 'Mega Menu' button in Enfold theme
* Fix: Mobile close button sometimes disappears (use options rather than transients to store CSS version and generation date)
* Fix: Sub menu items in mega menus don't appear on mobile when flex styling is used
* Fix: Do not apply collapse children class to tabbed menu items
* Improvement: Use more reliable/cleaner method to add toggle bar html to menu output
* Accessibility: Change standard menu toggle span to button, for NVDA screen readers

= 3.5 =

* New: Dedicated Elementor Widget
* Accessibility Improvement: Add presentation role to grid layout containers to prevent NVDA from announcing them
* Accessibility Improvement: Add aria-hidden attribute to arrow indicators
* Accessibility Fix: Pressing Enter on standard mobile toggle button now opens/closes mobile sub menu
* Improvement: Use style attributes on grid layout to define number of rows and columns, in preparation for using CSS Grid styling
* Improvement: Refactor mobile CSS, remove usage of :has
* Improvement: Refactor second and third level item styling so that it can be used within tab sub menus without being duplicated
* Improvement: Refactor method for adding close button HTML to menu output
* Improvement: Refactor JS: remove usage of data-has-click-event attribute
* Fix: Fix styling of mobile menu as it transitions from open to closed
* Fix: Error loading scss in some instances

= 3.4.1 =

* Fix: PHP 5.6 compatibility

= 3.4 =

* New: Allow off canvas menus to be 100% wide
* New: Add option to Theme Editor to add a Close icon to off canvas mobile menus
* Accessibility Fix: Remove 'aria-haspopup' attribute
* Fix: Dynamic sub menu width calculation bug
* Accessibility Improvement: Escape key now closes sub menus sequentially
* Improvement: Small refactor of maxmegamenu.js
* Improvement: Set default mobile menu type to Off Canvas

= 3.3.2 =

* Fix: CSS validation error (move @charset rule to first line)
* Fix: jQuery migrate warnings (change unbind to off)
* Accessibility Fix: On mobile, when pressing enter on the parent of a hidden submenu, follow the link
* Fix: PHP warning when activating plugin for first time using PHP 8.2
* Fix: When CSS Output has been set to 'Disabled', do not automatically set it back to 'Output in Head' if generation of the CSS file fails

= 3.3.1 =

* Accessibility Improvement: Ensure items within hidden off canvas menu cannot be focused using keyboard
* Fix: 'Desktop' mode detection when using browser zoom
* Fix: Conflict with Darklup Pro (and possibly other plugins which use scssphp library)
* Fix: Always use 'direct' filesystem method to generate style.css file
* Fix: jQuery migrate warnings
* Security fix: Add nonce check to sandbox URL. Thanks to patchstack for reporting.

= 3.3 =

* Fix: PHP 8.2 compatibility (update scssphp library to v1.11.1)
* Notes: If you have problems with CSS Compilation (menu appears unstyled) add the following to your wp-config.php file:
`define('MEGAMENU_SCSS_COMPILER_COMPAT', true);`
* Fix: Conflict with Salient when enabled on Multisite
* Fix: Improve efficiency of key press detection
* Accessibility Improvement: Using keyboard navigation on mobile, respect the 'Mobile sub menu behaviour' setting (do not auto close sub menus)
* Accessibility Improvement: Fix issue with NVDA/screen readers not able to open sub menus using Enter key

= 3.2.4 =

* Change: Remove "visibility: visible;" rule from menu UL
* Fix: Warning with Ninja Popups plugin
* Accessibility improvement: Space bar can now be used to toggle visibility of mobile sub menu
* Accessibility improvement: Up/down keys can be used to navigate top level menu items in mobile sub menu
* Accessibility improvement: Add 'Keyboard Highlight Outline' styling option to theme editor
* Accessibility improvement: Add outline to entire search form when using keyboard navigation
* Fix: Using left/right arrow keys to navigate top level menu items when a search box is in the menu
* Improvement: Remove 'display' inline CSS attribute when mobile menu is opened/closed

= 3.2.3 =

* Fix: Check the walker property exists before adding menu toggle to HTML output
* Fix: PHP 8.1 warning
* Fix: Conflict with The Bluehost Plugin

= 3.2.2 =

* Fix: Position of aria-expanded and aria-haspopup attributes
* Fix: Do not use ':has' selector in CSS unless required

= 3.2.1 =

* Fix: Nested collapsed children CSS

= 3.2 =

* Revert: Remove tabindex from arrow indicator due to HTML validation errors, restore pre 3.1 tab/focus behaviour
* New: Introduce experimental "MEGAMENU_EXPERIMENTAL_MOVE_ARROW" option to move arrow indicator HTML alongside the link element and allow separate keyboard focus (requires clearing the CSS Cache after enabling)
* Fix: PHP 8.1 compatibility

= 3.1.1 =

* Fix: Pressing Enter on a menu item where the arrow indicator has been hidden should first show the sub menu, then follow the link.
* Fix: Mobile menu slides down, but does not slide back up
* Improvement: Make it possible to dequeue hoverIntent without causing JavaScript errors

= 3.1 =

* Accessibility improvement: sub menus no longer appear automatically when parent items are tabbed to. Each sub menu arrow indicator can now be tabbed to and activated (by pressing Enter) independently. Note: it is required to clear the CSS cache to enable correct focus highlighting of the arrow indicators when using keyboard navigation, see megamenu.com for a demonstration.
* Accessibility improvement: add "aria-current" attribute to current menu items
* Accessibility improvement: space bar key press on sub menu indicator now shows/hides sub menu
* Accessibility improvement: add role='button' to sub menu indicator arrow
* Accessibility improvement: add aria-label attribute to sub menu indicator arrow which identifies the sub menu that will be opened/closed when activated
* Fix: Correct Required WordPress version (5.0)
* Fix: Prevent CSS from being repeatedly regenerated in Block Editor pages when using CSS "Output in head" option
* Fix: Toggle bar disappears when specifying custom container_aria_label

= 3.0 =

* New feature: Add Gutenberg Block. Restores the *Appearance > Menus* page for FSE (Full Site Editing) themes and adds a new Max Mega Menu block to display a menu location.
* New feature: Add Reusable Block widget. Allows block content to be saved as a Reusable Block and displayed within sub menus.

= 2.9.8 =

* Fix: Delay forcing the mobile sub menu width until after the 'mega-menu-open' class has been added
* Fix: Add quotes to font families that contain a number, e.g. 'Baloo 2'

= 2.9.7 =

* Fix: Position of Toggle Bar Designer in theme editor when using PHP 8
* Update: Language files

= 2.9.6 =

* Fix: Text decoration CSS on top level item links
* Fix: PHP warning in widget class
* Fix: PHP 8 compatibility

= 2.9.5 =

* Improvement: Update Menu Locations screen design to make it clearer that locations can be expanded to view available options

= 2.9.4 =

* Improvement: Styling improvements to color picker
* New feature: Add "Close sub menu after click" option to menu item options
* New feature: Add "First click will follow the link (the arrow must be used to toggle sub menu visiblity)" to second click options
* Fix: PHP 8.0 compatibility
* Fix: Expanded mobile sub menus collapse if page background is clicked, even when "Mobile state" is set to "Expand all"
* Fix: Only reverse right aligned items on mobile when the menu orientation is Horizontal
* Fix: Widgets without any content will no longer be output (instead of displaying the widget ID)

= 2.9.3 =

* Fix: Update spectrum.js to 1.8.1 (fixes broken colour palette)

= 2.9.2 =

* New: Add Mobile Sub Menu Default State option to menu location settings
* New: Add support for 'expand-on-mobile' custom class to expand sub menu by default on mobile
* Fix: Theme export always exported the 'Default' theme
* Fix: Check depth property exists for compatibility with plugins that dynamically add items to the menu
* Improvement: Localise widget title string

= 2.9.1 =

* Fix: Error when clearing cache on some installations
* Fix: Menu item ordering incorrect on some installations
* Fix: Invalid 'max-width' CSS rule
* Fix: Conflict with Eduma theme - only load scss class when required
* New: Add support for 'never-highlight' custom class
* New: Add new dashicons introduced in WordPress 5.5

= 2.9.0.2 =

* Fix: Active Menu Instance incorrectly applied

= 2.9.0.1 =

* Fix: Ordering of widgets when displayed within a standard mega menu

= 2.9 =

If you have PHP Opcache enabled you may want to update to WordPress 5.5 before applying this update, as it includes this change:

https://make.wordpress.org/core/2020/07/27/opcode-cache-invalidation-in-wordpress-5-5/

This release continues to pave the way for the new Appearance > Menus screen coming in WordPress 5.6 by allowing all location related settings to be managed from the Mega Menu > Menu Locations page.

* Improvement: Click Event Behaviour, Mobile Menu Behaviour, Menu Item Descriptions, Unbind JavaScript Events, Prefix Menu Item Classes and Active Menu Instance options have been moved from the General Settings page and can now be configured per menu location on the updated Mega Menu > Menu Locations page.
* Improvement: Move theme import/export options to theme editor page
* Improvement: Improve flow for creating new menu locations
* Improvement: Add overflow-behaviour to offcanvas menu
* Improvement: Remove jquery accordion dependency on nav-menus.php
* Improvement: Trigger custom events when the mobile menu is opened and closed
* New: Add container option to specify whether menu should be wrapped in a `div` or a `nav` element
* Experimental: Add sandbox option to preview your menu (without theme interference)
* Fix: Indent third level items in mobile menu
* Fix: Divi adding linting to Custom CSS area of menu theme
* Fix: Indent third level items in mobile menu
* Fix: Ensure page remains scrollable when off canvas mode is enabled, when the off canvas menu is open, and when the browser window is resized from mobile to desktop

= 2.8 =

* New: Allow menu location settings to be adjusted from the Mega Menu > Menu Locations page
* Fix: Trim "Panel Width" settings in theme editor to prevent attributes from being malformed
* Fix: Hover text decoration not applied when Icon Position is set to "Top"
* Fix: Divi reload bug, ensure sidebar is registered on front and back end
* Fix: Collapsable sub menus open and close themselves in mobile view

= 2.7.7 =

* Refactor: Improve method to determine the depth of a menu item (when loading menu item options in back end)

= 2.7.6 =

* Fix: Revert "Refactor: Improve method to determine the depth of a menu item", causing infinite loop on some installations

= 2.7.5 =

* Improvement: Add megamenu_javascript_handle filter
* Improvement: Tidy up CSS for backwards compatibility with previous versions of Pro
* Improvement: Pave the way for removing JavaScript localisation by moving hover intent options to wrap attributes
* Improvement: Allow third level items to be distributed over 6 columns (previously 4) (requires clearing the Menu CSS Cache)
* Improvement: Increase number of available columns for "Mega Menu - Standard Layout" from 9 to 12 (requires clearing the Menu CSS Cache)
* Fix: Unquote font family CSS when Reset Widget Styling is enabled
* Fix: Edge case PHP warning when using widget
* Fix: Workaround for when wp_get_theme() fails to return name of active theme
* Fix: Correctly sanitise theme import data and escape output. Thanks to polyplanet.de for reporting this!
* Refactor: Decouple menu items lightbox options from nav-menus.php screen. When opening lightbox settings on nav-menus.php, use PHP to determine these values rather than JavaScript
* Refactor: Improve method to determine the depth of a menu item

= 2.7.4 =

* Fix: Allow double quotes in custom font names
* Fix: Border radius on Flyout Menus
* Fix: PHP 7.4 warning in theme editor
* Fix: Unable to select/paste text within HTML replacement editor using Safari
* Fix: Intermittent issue with Image Widget settings not loading correctly in back end
* Improvement: Add support for MEGAMENU_SCRIPTS_IN_FOOTER constant in wp-config.php

= 2.7.3 =

* Improvement: Styling updates for WordPress 5.3
* Improvement: Add script localisation for spectrum
* Improvement: Always show WooCommerce Tags and Categories meta boxes on nav-menus.php
* Fix: Compatibility fix for TemplatesNext ToolKit (menu item settings inaccessible)
* Fix: Default white-space to normal in menu CSS
* Fix: Unsaved changes prompt incorrectly appears when changing menu icon
* Fix: Disable Link cursor style
* Fix: Edge Case PHP Warning

= 2.7.2 =

* Improvement: Show warning if there are unsaved changes when closing the menu item settings lightbox
* Improvement: Admin styling updates for menu item settings
* Improvement: Convert select "Yes/No" dropdowns to checkboxes
* Fix: CSS compilation fails when theme directory name contains dots and spaces
* Fix: Arrow position in FireFox - apply display: inline;
* Fix: Remove the delay in removing the "mobile-open" body class when mobile effect is disabled
* Fix: Add extra checks before initialising codemirror

= 2.7.1.4 =

* Fix: Residual styling on arrows - apply display: inline-block;

= 2.7.1.3 =

* Fix: Arrow drops onto new line in IE11 and in some other situations

= 2.7.1.2 =

* Fix: Menu item alignment when top padding has been applied to top level menu items

= 2.7.1.1 =

* Fix: Sub Menu Box Shadow

= 2.7.1 =

* Fix: Mobile Sub Menu - Force Width setting

= 2.7 =

* Change: No longer use ":after" pseudo element to display arrows. Use 'span.mega-indicator' instead. This allows the arrows to control the sub menu independently of the menu text. Custom CSS targeting `a.mega-menu-link:after` should be updated to target `a.mega-menu-link > span.mega-indicator:after`.

* New: Off canvas mobile options under Appearance > Menus > Max Mega Menu Settings > Effect (Mobile). Remember to clear any CSS caching or minification plugins if you have problems activating this functionality.
* New: "Collapse sub menu" option to hide third/fourth level items within mega menus
* New: Option to distribute third level items over multiple columns within mega menus
* New: Options in the theme editor: Border & Text Align options for Second & Third Level Menu Items, Mobile Sub Menu Padding, Toggle Bar Border Radius, Off Canvas Menu Width & Padding
* New: 31 new Dashicons introduced in WordPress 5.2
* Improvement: Allow comma separated values for Active Menu Instance
* Improvement: Add checks around loading CodeMirror to avoid conflicts
* Improvement: Allow Panel Width (Inner) to be specified in pixels (grid layout only)
* Improvement: Default "Second Click Behaviour" to "First click opens sub menu, second click follows link"
* Improvement: Add support for 'MEGA_MENU_HIDE_CSS_NAG' constant
* Fix: Allow space in input boxes when using tab navigation
* Fix: Very long titles make save button inaccessible in menu item options
* Fix: Select2 conflict with WP Job Manager
* Fix: Mobile sub menu animation sometimes "jumps" when using slide animation

We hope you enjoy Max Mega Menu and the new updates. If you have a spare moment please leave us a quick [review](https://wordpress.org/support/plugin/megamenu/reviews/#new-post). Thanks!

= 2.6 =

* Improvement: Use core version of CodeMirror (requires WordPress 4.9+)
* Improvement: Performance on grid layout sub menus
* Improvement: Accessibility - keyboard navigation and screen reader improvements
* Improvement: Allow a container_id to be specified as an Active Menu Instance
* Improvement: Swap out admin menu icon from font icon to SVG
* Fix: JS Lint JavaScript
* Fix: Compatibility with ACF Pro Select2 fields
* Fix: WPML Language selector. Language selector position now respects the position set in the WPML options
* Fix: Apply 'no-headers' styling to grid layout sub menus
* Fix: 'Hide Sub Menu on mobile' option doesn't apply to mega menus
* Fix: Prevent CSS from being auto loaded
* Fix: Grid Layout: Title and description are pushed below the icon when the description wraps onto two lines
* Change: Always show mega-indicator arrow on mobile (allows for unbinding events from the link itself)

= 2.5.3.2 =

* Fix: Dynamic Sub Menu Widths for tabbed sub menus
* Fix: Remove outline from animated toggle block

= 2.5.3.1 =

* Fix: jQuery v3 compatibility
* Fix: Mobile Menu not working in FireFox dev tools
* Fix: Animated toggle block vertical positioning

= 2.5.3 =

* New: Animated Menu Toggle Block
* Fix: Unable to change the number of columns on a newly added menu items within the "Mega Menu - Standard Layout" sub menu builder
* Fix: Hide on mobile/desktop options for items within Mega Menu - Grid Layout sub menus
* Fix: Residual Styling for :before :after pseudo elements
* Fix: Conflict with uikit.js
* Fix: Calculate dynamic submenu widths on page load (thanks to floq-design for the suggested fix!)
* Fix: Remove hover styling from top level menu items on mobile (as Safari continues to apply the hover styling even once the item is deselected).
[How to apply hover styling for your mobile menu](https://www.megamenu.com/documentation/how-to-apply-hover-styling-to-top-level-items-on-mobile/)
* Fix: Close mobile menu when page background is clicked
* Fix: Compatibility with Elementor Pro sticky header
* Fix: Residual styling on span.mega-indicator

= 2.5.2 =

* Fix: Revert "When WPML is installed, do not override the wp_nav_menu_args "menu" parameter to allow WPML to display the correct menu (removing the requirement to enable the WPML "Adjust IDs for multilingual functionality" option)"
* Improvement: Make PHP Function and Shortcode textareas readonly

= 2.5.1 =

* Improvement: Redirect to theme editor page after importing a menu theme
* Improvement: Show a warning if attempting to edit a menu theme that is not actually applied to a menu
* Improvement: Add warning to the auto generated style.css file not to manually edit auto-generated CSS
* Improvement: Add clearfix to mobile menu
* Improvement: Add notice to Navigation Menu widget to let users know that the Max Mega Menu widget should be used, if the intention is to display a mega menu
* Improvement: Rename admin JS and CSS handles to "maxmegamenu" (from "mega-menu") to avoid conflicts
* Improvement: Detect when Clearfy plugin is installed and 'disable dashicons' has been enabled
* Improvement: Styling reset added (transition) for improved theme compatibility
* Improvement: Detect and clear "Breeze" cache when changes are made to a menu
* New Feature: Add "Mobile Sub Menu - Overlay Content" option to theme editor
* New Feature: Add "Mobile Sub Menu - Force Width" option to theme editor
* Fix: Unbind events from li.mega-menu-column and li.mega-menu-row elements (when Unbind Events is set to true)
* Fix: Hide widget and column selector from mega menu builder when sub menu type is set to "Mega Menu - Tabbed"
* Fix: Strip slashes when using shortcodes in Menu Toggle mobile toggle block
* Fix: When WPML is installed, do not override the wp_nav_menu_args "menu" parameter to allow WPML to display the correct menu (removing the requirement to enable the WPML "Adjust IDs for multilingual functionality" option)
* Fix: Remove box-shadow from menu items on mobile menu when Menu Item Divider is enabled
* Fix: Apply CSS resets to mega-menu-row and mega-menu-column elements
* Fix: Apply 'mega-megamenu' class to standard layout sub menus within tabbed mega menus

= 2.5 =

* New Feature: On mobile, clicking the "Up" arrow (indicating that a sub menu is open) will close the sub menu. This feature will be enabled the next time the CSS is regenerated for the menu, or can be manually activated by going to Mega Menu > Tools > Clear CSS Cache.
* Fix: Menu Themes will no longer be shared across sites in a multi site network (for new installations only, existing installations will not be affected)
* Fix: PHP Warning in Mega_Menu_Menu_Item_Manager::get_grid_column()
* Fix: Theme export URL
* Improvement: Add megamenu_javascript_dependencies filter
* Improvement: Styling resets added (max-height, pointer-events and sub menu arrow indicators) for improved theme compatibility
* Improvement: Add support for "disable-collapse" class on menu items, to stop sub menus disappearing until the page background is clicked
* Improvement: Improved RTL admin styling

= 2.4.2 =

* Improvement: Add Mobile Font (Hover) and Mobile Menu Item Background (Hover) options to theme editor
* Fix: Add vendor prefixes to toggle block CSS to improve compatibility for old iPhones
* Fix: Desktop menu visibility when Mobile Effect is set to slide and the browser is resized between desktop - mobile - desktop
* Fix: Indent fourth and fifth level menu items in grid layout sub menus
* Fix: Remove webkit tap highlight color on mobile toggle bar
* Improvement: Enable dynamic_sidebar_params filter when MEGAMENU_DYNAMIC_SIDEBAR_PARAMS constant is true
* Improvement: CSS overrides/resets - word-wrap on menu item titles, transitions on anchors, visibility on h4 elements
* Improvement: Use "max-mega-menu" class instead of "mega-menu" to avoid conflicts with themes that already use a "mega-menu" class

= 2.4.1.5 =

* Improvement: Detect Hummingbird as a caching plugin
* Improvement: Accessibility - add aria-label attribute to links where "Hide text" has been enabled
* Fix: Mobile toggle block logo width

= 2.4.1.4 =

* Fix: Issue with "Reset Widget Styling" option not working correctly. Thanks to fsminoz for reporting this!

= 2.4.1.3 =

* Fix: Revert/Back out CSS which changed how menu item descriptions and top aligned icons. Restore related CSS to how it was in v2.4.
* Fix: Mobile Toggle Blocks wrapping onto 2 lines
* Fix: Mobile Toggle Icon Position before/after setting
* Fix: Grid sub menu styling in Twenty Sixteen
* Change: Fallback to using Flex Layout (rather than backwards compatible layout) if the css_version transient is missing

= 2.4.1.2 =

* Fix: Centrally aligned mobile toggle blocks
* Fix: Logo width in mobile toggle blocks

= 2.4.1.1 =

* Fix: Impossible to save theme if the mobile toggle block Text Size option is deleted, then the theme saved, then the Text Size option is reinstated.
* Fix: Width of menu item descriptions within sub menus

= 2.4.1 =

* Change: WCAG accessibility fix (do not use "content" CSS for mobile menu toggle block text). Important: If you have applied custom styling to the menu toggle block you may need to update it.
* Change: To avoid CSS conflicts, when a menu item has a custom icon, use "mega-custom-icon" class instead of "custom"
* New: Slide animation option for mobile menu
* Improvement: Add font size and icon size options to mobile menu toggle block
* Improvement: Use Flexbox to accurately align centrally aligned menu toggle blocks
* Improvement: Use Flexbox to properly format flyout menu items with sub menus, icons and descriptions
* Improvement: Experimental: Allow flyout menus to have dynamic widths
* Improvement: Option to set the total number of columns per row in the grid layout
* Improvement: Show warning if CSS "Save to filesystem" failed to write CSS due to folder permissions
* Fix: Tabs now respect 'second click behaviour' option
* Fix: Admin styling not loading correctly on Russian sites (and possible other languages)
* Fix: List (incorrectly) created PolyLang menu locations so that they can be deleted/renamed
* Fix: Menu Item Titles with <br> tags break mega menu settings panel
* Fix: "Save" button not accessible in menu item settings on smaller resolutions
* Fix: PHP Warnings
* Fix: Flyout menu border radius when shadow is applied
* Fix: Menu locations incorrectly listed as active in theme selector dropdown
* Fix: Mobile sub menu clicks not working in GeneratePress
* Fix: Compatibility fix for WP Disquz media uploader
* Fix: Items output incorrectly when using Grid Layout within tabbed sub menus
* Fix: Only apply dynamic sub menu widths to top level mega menus


= 2.4 =

* New (BETA): Grid Layout Option for Mega Menus
* Fix: Keyboard navigation for mobile menu
* Improvement: Grey out mobile toggle options when "Disable mobile toggle" is checked
* Improvement: Grey out all mobile options when "Responsive Breakpoint" is set to 0px
* Improvement: Warn users that menu theme edits may not show up when caching, CDN or minification plugins are installed
* Improvement: Better warning/error messages when theme changes fail to save
* Refactor: CSS and general behind the scenes improvements
* Fix: jQuery Migrate notices (admin)
* Fix: Authenticated XSS issue. Thanks to detectify.com for discovering it and pluginvulnerabilities.com for reporting it!

= 2.3.8 =

* Fix: Compatibility fix for Reamaze plugin
* Fix: Respect the 'Unbind JavaScript Events' setting on mobile menus
* Improvement: Add support for vh/vw units in theme editor
* Change: Don't close open sub menus when mobile toggle is clicked

= 2.3.7.1 =

* Fix: Conflict with Site Origin Page Builder

= 2.3.7 =

* Compatibility with WordPress 4.8 Text and Media Widgets
* Fix: Compatibility with SiteOrigin Page Builder Layout builder
* Improvement: Add support for MEGAMENU_SHARE_THEMES_MULTISITE constant
* Improvement: Process shortcodes in mobile toggle block open and closed text

= 2.3.6 =

* Fix: Mobile breakpoint detection
* Fix: Increase wp_nav_menu_args priority to fix conflict with Thim-Core (Eduma theme)
* Fix: Add tabindex to items where the link has been disabled
* Fix: Deleting newly added mobile toggle blocks
* Improvement: Add mega menu button to unsaved menu items
* Improvement: Enable descriptions and disable css prefix of menu item classes by default (for new users only)
* Improvement: Add mobile font color to theme options
* Improvement: Improve error shown when failing to save theme
* Improvement: Improve message shown when menu is not tagged to a location
* Improvement: Attempt to raise memory limit when generating CSS
* Improvement: Enable highlight current item by default
* Improvement: Show warnings when CSS output is set to disabled
* Improvement: Add image widget option to available widgets, even if not installed
* Improvement: Update translations
* Improvement: Add megamenu_submitted_settings_meta filter

= 2.3.5 =

* Fix: Image Widget Deluxe extra options not displaying
* Fix: Don't reverse the order or right aligned items in the mobile menu for RTL languages
* Fix: Keyboard navigation

= 2.3.4 =

* New: Automatic integration for GeneratePress and Twenty Twelve (hide duplicate mobile button)
* New: "Icon Position" option added in the menu item settings (left, top, right) (requires clearing the Mega Menu CSS under Mega Menu > Tools)
* Fix: JavaScript fix for tabbed mobile menus

= 2.3.3 =

* Fix: Compatibility with WPML Language switcher
* Fix: Remove max height from CSS Editor

= 2.3.2 =

* Fix: Theme changes not being applied when PolyLang used in conjunction with the "Output in <head>" option
* Fix: JavaScript error when a dynamic width has been used for the sub menu, but the matching element does not exist on the page

= 2.3.1 =

* Improvement: Theme Editor switched to tabbed interface
* Improvement: Theme Editor now uses AJAX save so you don't lose your place in the theme editor
* Improvement: Allow Custom CSS editor to increase in size
* Improvement: Test theme CSS compilation before saving
* Improvement: Add support for 9 columns
* New: Option to stop MMM from unbinding JavaScript events from the menu
* New: Option to stop MMM from prefixing custom CSS classes with 'mega-'
* New: Add automatic integration for Twenty Seventeen
* New: Add automatic integration for Zerif and Zerif Pro
* New: Add force left menu item alignment option
* New: Add support for "no-headers" custom CSS class
* Fix: Mobile sub menu width when resizing screen and using Dynamic sub menu widths
* Fix: Issue where click events are unbound from all menus on page
* Fix: "Disable link" styling when link is within a mega menu
* Fix: Stop sub menus reappearing on hover
* Fix: Account for scrollbars when determining sub menu width
* Fix: Conflict with Maps Builder plugin

= 2.3 =

* New Feature: "Hover" event added (options are now Hover Intent, Hover or Click)
* New Feature: Menu Item Description support added
* New Feature: Add "Active Menu Instance" setting to allow mega menu to only be applied to an individual instance of a wp_nav_menu call (rather than all of them)
* Fix: Hover not working on some devices with touch screens. This has been tested for Hover, Hover Intent and Click on:
Mac FireFox/Safari/Chrome, Windows Edge/IE9/IE10/IE11/FireFox/Chrome, iPhone, iPad Chrome/Safari, Android Default/Chrome. If you have problems with touch or hover, please post in the support forums detailing exactly which Operating System, Browser and Event you are using so that I can reproduce the issue here.
* Fix: Mobile menu now always switches to click, even on desktops
* Fix: Responsive Breakpoint validation
* Fix: Swiping background on touch devices hides sub menus
* Fix: Remove margin from right aligned menu items on mobile
* Fix: Apply hover styling to current-page-ancestor
* Fix: Fix WPML cache clearing when CSS Output is set to Output in head
* Fix: Allow single quotes in theme editor custom CSS
* Fix: Allow single quotes in Menu Toggle toggle block text
* Fix: Improve theme editor settings validation
* Change: Remove permanent 'Go Pro' nag from Plugins page.
* Change: Add "mega-menu-location" body class when MMM is enabled for a location to pave the way for automatic theme integration
* Improvement: Add ".mega-multi-line" CSS to aid display of menu items with br tags in title

= 2.2.3.1 =

* Fix: JavaScript fix for themes/plugins that force WordPress to load outdated versions of jQuery (CherryFramework)

= 2.2.3 =

* Fix: Mega sub menus not correctly closed on mobile when effect is set to Fade
* Fix: Cursor styling for disabled links
* Fix: Apply animation to closing sub menus
* Fix: Bring megamenu button forward on nav-menus page
* Fix: Replace deprecated jQuery 'addSelf' with 'andBack'
* Improvement: Theme Editor usability. Add color palette to color picker. Add Copy Color option
* Improvement: Only prompt for SCSS compilation when current CSS is outdated
* Change: Indicate whether style.css file was generated from core or custom version of megamenu.scss

= 2.2.2 =

* Fix: Save button missing from menu locations
* Fix: Compatibility with 'Profit Builder' plugin
* Fix: Remove outline from mobile toggle
* Fix: Make mobile toggle blocks editable as soon as they're added to the toggle block designer
* Change: Refactor detection of mega menu type submenus

= 2.2.1 =

* Fix: Self closing div tag in toggle blocks
* Fix: Mobile Menu Background / Conflict with MaxButtons

= 2.2 =

* New feature: CSS3 dropdown animations
* New feature: Animation speed setting
* New Feature: Accessibility (allow tab navigation of menus)
* Improvement: Load widgets.php scripts on nav-menus.php page to improve widget compatibility
* Improvement: Remove upgrade nags from icons tab
* Improvement: Add search to icons
* Improvement: Preselect last edited theme in theme editor
* Improvement: Only allow widget titles to be dragged in menu builder
* Improvement: Add 'Mobile menu background' and 'Disable mobile toggle' settings to theme editor
* Fix: Move toggle block IDs to classes to avoid validation errors
* Fix: Replace deprecated jQuery 'live' function calls with 'on'
* Fix: select2.png 404 in admin
* Fix: Reinstate icon margin on sub menu items when parent item has 'Hide text' enabled
* Fix: Active menu item border color
* Fix: Third level menu item visibility when JS is disabled
* Fix: Compatibility with Conditional Menus
* Fix: Compatibility with WordFence
* Fix: Compatibility with Image Widget Deluxe
* Fix: Widget titles wrapping onto two lines in mega menu builder
* Fix: Admin elements disappearing randomly in webkit browsers
* Change: Reset Widget Styling theme option - default changed from 'On' to 'Off'

= 2.1.5 [13/04/2016] =

* Change: Allow "Hide Text" option to be used on second level menu items

= 2.1.4 [11/04/2016] =

* Fix for WordPress v4.5: Unable to save mega menu settings on Appearance > Menus page
(Works around this change to core: https://core.trac.wordpress.org/changeset/36426)
* Change: Allow textarea fields in toggle blocks
* Change: Remove margin from Spacer toggle blocks

= 2.1.3 [21/03/2016] =

* Fix: JSON Theme Export
* Fix: "Output in <head>" CSS option edgecase (not working when the static CSS file exists but is not writable)
* Change: Don't apply Menu Padding theme setting to mobile menu (revisited - using a different method used to allow desktop padding to still be overridden in Custom Styling area)

= 2.1.2 [15/03/2016] =

* New feature: Mobile Toggle bar height setting added
* Fix: CSS "Don't output CSS" setting
* Change: Don't apply Menu Padding theme setting to mobile menu

= 2.1.1 [14/03/2016] =

* Fix: PHP Warnings
* Fix: SCSS variable doesn't exist warning
* Change: Reverse right aligned menu items in the mobile menu on window resize instead of reload
* Change: Some updates to the mobile toggle designer to ease extending the functionality with filters

= 2.1 [14/03/2016] =

* New Feature: Drag and drop designer for the mobile toggle bar
* Fix: WPML Language switcher flags
* New Feature: Export menu theme in PHP format (for inclusion in a functions.php file)
* Change: Remove CSS Enqueue via admin-ajax.php option due to slow performance

= 2.0.1 [07/01/2016] =

* Fix: Typos in the Theme Editor
* Fix: CSS Compilation Failed error for Helping Hands (and possibly other themes)
* Fix: Regenerate CSS after clearing cache to fix a conflict with caching plugins - ensure style.css always exists
* Fix: Enqueue menu CSS before the theme CSS, as it was pre 2.0
* Change: Theme Editor accordion open by default (to avoid JS conflicts which make it impossible to open the closed panels)
* Change: Admin Styling toned down
* Change: Hide mobile sub menu option moved to "Sub Menu Options" section
* New Feature: Sub Menu Inner Width setting added
* Improvement: Update Dashicons

= 2.0 [28/12/2015] =

* New feature: Allow second level menu items and widgets to be placed on the same row/mixed together within mega menus
* New feature: Mobile Styling options added to theme editor
* Improvement: Styling updated throughout
* Improvement: Theme Editor accordionised
* Improvement: Move JS to footer, unbind previously bound events from menu (for improved theme compatibility)
* Improvement: Basic validation added to Theme Editor
* New feature: Hide on mobile, Hide on desktop and Hide submenu on mobile options added
* Improvement: Display column count on widgets within the mega menu builder
* Fix: Getting started message displayed every time plugin is deactivated/activated
* Improvement: Clear cache nag now clears the cache instead of taking user to the Tools page
* Fix: Polylang fixes
* Improvement: Getting started link takes the user to menus page and highlights mega menu options
* Improvement: Dropdown theme selector now displays which menu locations the theme is applied to

= 1.9.1 [20/10/2015] =

* New feature: Reverse the order of right aligned menu items on mobiles (so they appear in the same order as they do in the desktop menu)
* Fix: Remove Modernizr support - causing conflicts with some themes
* Fix: Collapsing of open flyout menus
* Fix: Active link styling not being applied to top level menu items when sub menus are open
* Fix: Polylang language switcher added to menu each time the Mega Menu settings are saved
* Fix: Polylang fixes

= 1.9 [14/09/2015] =

* New feature: WPML Support
* New feature: Polylang Support
* New feature: Added 'Reset Widget Styling' option to theme editor
* New feature: Page Builder by Site Origin support (Layout Builder widget now works within Mega Menus)
* Change: Remove Appearance > Max Mega Menu redirect
* Change: Update touch detection method. Use Modernizr if available.
* Change: Make hoverintent interval filterable
* Change: Refactor JS
* Change: Allow animation speeds to be changed using filters
* Fix: Unable to uncheck checkboxes in menu themes
* Fix: Compatibility with Pinboard Theme (dequeue colorbox)
* Fix: Mobile Second Click option reverts to default
* Fix: Fix initial fade in animation
* Fix: Sub menus within megamenus collapsing when Effect is set to 'Slide'

= 1.8.3.2 [30/07/2015] =

* Fix: Conflict with Add Descendents as Sub Menu Items plugin, where items are added resulting in an unordered list of menu items

= 1.8.3.1 [30/07/2015] =

* Fix: Conflict with Add Descendents as Sub Menu Items plugin, where items are added to the menu and given a menu_item_parent ID of an item that doesn't exist in the menu

= 1.8.3 [28/07/2015] =

* New feature: Add accordion style mobile menu option
* New feature: French Language pack added (thanks to Pierre_02!)
* Change: Check MMM is enabled for the menu before enabling the Mega Menu button on each menu item
* Change: Add '300' and 'inherit' options to font weight, add 'megamenu_font_weights' filter
* Change: Move mega menu settings page from under Appearance to its own Top Level menu item (since the plugin options are no longer purely appearance related)
* Fix: Second row menu items not correctly being forced onto a new line
* Fix: PHP warning when widget cannot be found (due to being uninstalled)
* Fix: Remove borders and excess padding from mobile menu (regardless of theme settings)
* Fix: Inability to undisable links on second level menu items
* Fix: Fix theme export/import when custom CSS contains double quotes
* Fix: Compatibility fix for SlideDeck Pro
* Fix: Compatibility fix for TemplatesNext Toolkit
* Fix: Widget title widths in mega menu editor
* Fix: IE9 blue background when semi transparent colors are selected in the theme editor

= 1.8.2 =

* Fix: PHP Warning preventing mega menu settings from loading

= 1.8.1 =

* Change: Add filters for before_title, after_title, before_widget, after_widget
* Change: Add widget classes to menu list items
* Fix: Detect protocol when enqueuing CSS file from FS
* Fix: Compatibility with WP Widget Cache
* Change: Convert 'enable mega menu' checkbox into a select for clarity

= 1.8 =

* New Feature: Menu Theme Import/Export
* New Feature: Create extra menu locations for use in shortcodes & the MMM widget
* Fix: Compatibility with Black Studio TinyMCE widget
* Fix: Save spinners not appearing in WordPress 4.2
* Fix: Empty mega menu settings lightbox (caused by conflicting plugins outputting PHP warnings)
* Fix: Incompatibility with Ultimate Member
* Fix: Icon colours in Avada Theme
* Change: Default CSS Output set to Filesystem
* Add max_mega_menu_is_enabled function for easier theme integration

= 1.7.4 =

* New Feature: Max Mega Menu widget to display a menu location within a sidebar
* Fix: Another Suffusion theme conflict (nested UL menus set to visibility: hidden)
* Improvement: Add :focus states

= 1.7.3.1 =

* Fix: A CSS conflict with Suffusion theme (and possibly others) which was uncovered in v1.7.3

= 1.7.3 =

* Theme Editor enhancements: Add hover transition option, second and third level menu item styling, top level menu item border, flyout menu item divider, widget title border & margin settings
* Fix: Apply hover styling to menu items when the link is hovered over (not the list item containing the link)
* Change: Use visibility:hidden instead of display:none to hide sub menus (for compatibility with Google Map widgets)
* Change: Disable automatic regeneration of CSS after update and install, prompt user to manually regenerate CSS instead

= 1.7.2 =

* Fix: Fire open and close_panel events after the panel has opened or closed
* Refactor: Build list of SCSS vars using an array
* Refactor: Use wp_send_json instead of wp_die to return json
* Refactor: Build URLs using add_query_var (WordPress Coding Standards)
* New feature: Add dropdown shadow option to theme editor

= 1.7.1 =

* Fix: Regenerate CSS on upgrade
* Fix: Mobile toggle on Android 2.3
* Fix: Error when switching themes (when CSS output is set to "save to filesystem")

= 1.7 =

* Fix: Apply sensible defaults to responsive menu styling regardless of menu theme settings
* Fix: Allow underscores and spaces in theme locations without breaking CSS
* Fix: Reset widget selector after selecting a widget
* Change: CSS3 checkbox based responsive menu toggle replaced with jQuery version (for increased compatibility with themes)
* Change: Front end JavaScript refactored
* Change: Leave existing sub menus open when opening a new sub menu on mobiles
* New feature: New option added for CSS Output: Output/save CSS to uploads folder
* New feature: Add text decoration option to fonts in theme editor
* New feature: Allow jQuery selector to be used as the basis of the mega menu width
* New feature: Add menu items align option to theme editor
* New feature: Add highlight selected menu item option to theme editor
* New feature: Add flyout border radius option to theme editor
* New feature: Add menu item divider option to theme editor
* New feature: Add second click behaviour option to general settings

= 1.6 =

* Fix: responsive collapse menu
* Fix: checkbox appearing on Enfold theme

= 1.6-beta =

* Change: Menu ID removed from menu class and ID attributes on menu wrappers. E.g. "#mega-menu-wrap-primary-2" will now be "#mega-menu-wrap-primary", "#mega-menu-primary-2" will now be "#mega-menu-primary".
* Fix: Polylang & WPML compatibility (fixed due to the above)
* Fix: Multi Site support (mega menu settings will need to be reapplied in some cases for multi site installs)
* Fix: Remove jQuery 1.8 dependency
* Change: Theme editor slightly revised

= 1.5.3 =

* Fix: Widget ordering bug when mega menu contains sub menu items (reported by & thanks to: milenasmart)
* Misc: Add megamenu_save_menu_item_settings action

= 1.5.2 =

* Feature: Responsive menu text option in theme editor
* Fix: Bug causing menu item to lose checkbox settings when saving mega menu state
* Fix: Mobile menu items disappearing
* Change: Refactor public js
* Change: jQuery actions fired on panel open/close
* Change: Tabify icon options
* Change: Show 'up' icon when mobile sub menu is open
* Change: Make animations filterable
* Change: Add filter for SCSS and SCSS vars
* Change: Add filter for menu item tabs
* Update: Update german language files (thanks to dirk@d10n)

= 1.5.1 =

* Fix: Bug causing menu item to lose checkbox settings when saving icon

= 1.5 =

* New feature: Change number of columns to use in Mega Menus (per menu item)
* New feature: Define how many columns each second level menu items should take up
* New feature: Hide menu item text
* New feature: Hide menu item arrow indicator
* New feature: Disable menu item link
* New feature: Align menu item
* Fix: Allow css to be cached when menu is not found
* Fix: Apply inline-block styling to second level menu items displayed in Mega Menu
* Fix: AJAX Error when widgets lack description (reported by and thanks to: novlenova)
* Improvement: Refactor extraction and setting of menu item settings

= 1.4 =

* Update: Admin interface improvements
* New feature: CSS Output options

= 1.3.3 =

* Fix: theme warnings (thanks to armandsdz!)
* Update: compatible version number updated to 4.1

= 1.3.2 =

* Theme Editor restyled
* Fix: Flyout menu item height when item wraps onto 2 lines
* Fix: Add indentation to third level items in mega panel

= 1.3.1 =

* Fix secondary menu bug
* Add option to print CSS to <head> instead of enqueuing as external file

= 1.3 =

* maxmenu shortcode added. Example: [maxmenu location=primary]
* 'megamenu_after_install' and 'megamenu_after_upgrade' hooks added
* 'megamenu_scss' hook added
* Fix: CSS automatically regenerated after upgrade
* Fix: Don't override the echo argument for wp_nav_menu
* Fix: Theme duplication when default theme has been edited
* Change: CSS cache set to never expire
* Added import SCSS import paths
* German Translations added (thanks to Thomas Meyer)

= 1.2.2 =

* Add support for "click-click-go" menu item class to follow a link on second click
* Remove widget overflow

= 1.2.1 =

* Fix IE11 gradients
* Fix hover bug introducted in 1.2

= 1.2 =

* Less agressive cache clearing
* Compatible with Nav Menu Roles
* UX improvements for the panel editor
* Hover effect on single items fixed
* JS cleaned up

= 1.1 =

* Added Fade and SlideDown transitions for panels
* Added panel border, flyout border & panel border radius settings
* JavaScript tidied up
* Ensure hoverIntent is enqueued before Mega Menu

= 1.0.4 =

* Italian translation added. Thanks to aeco!

= 1.0.3 =

* Add Panel Header Font Weight theme setting
* Allow semi transparent colors to be picked

= 1.0.2 =

* Update minimum required WP version from 3.9 to 3.8.

= 1.0.1 =

* Fix PHP Short Tag (thanks for the report by polderme)

= 1.0 =

* Initial version

== Upgrade Notice ==
