=== LW Translation Check for Polylang ===
Contributors: lwitsolutions
Tags: multilingual, translation, polylang, hreflang, language
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.5.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find missing and unpublished translations and links to the wrong language on Polylang sites. Relink lost translations after confirmation.

== Description ==

On a multilingual site, gaps are easy to miss: an article is live in English while its German version is still a draft,
a translation exists but was never linked to its original, or a Polish article links to the English version of a
page although a Polish translation is published.

LW Translation Check for Polylang finds these cases for sites that use Polylang (free or Pro) with at least two languages. Open Tools > Translation
Check, choose a content type and scan it in batches or all at once. Each finding has an edit link.

The scan reports:

* Published content without a linked translation in one or more site languages.
* Translations that are still a draft, pending review, scheduled, private or in the trash while another language is published. Scheduled translations show their date and time.
* Content without any language.
* Links in the content that point to another language version although a translation in the item's own language is published, with the link text and the address to use instead.

For a missing translation, the report offers Polylang's own "add translation" screen for each missing language and
suggests up to three existing items in that language: same content type, dated within seven days of the published
version, not yet linked to a translation in any of the group's languages. Items with the same featured image or the
same number in the title rank higher. After you click "Link as translation" and confirm, the plugin links both items
through Polylang's API function `pll_save_post_translations()`. This is the only change the plugin can make; the scan
itself only reads.

The findings can be filtered by kind, searched, and downloaded as a CSV file for the people who translate.

= Scope and limits =

* Saved content of the selected type, including drafts, scheduled, pending and private items the user can edit.
* Links are resolved on this site with WordPress's own URL matching. No URL is requested. Menus, widgets, shortcodes and dynamic blocks are not rendered.
* Each batch inspects up to 10 items and at most 100 links per item; an item with more links is reported as partly checked.
* Taxonomy terms (categories, tags) and strings are not checked.
* WPML and other multilingual plugins are not supported.

= Privacy =

No external requests, telemetry, cookies, visitor tracking or remote libraries. No report, setting or scheduled task is
stored. Reports are returned to the requesting user's browser only; the CSV file is created in that browser.

== Installation ==

1. Install and activate Polylang and set up at least two languages (Languages > Languages).
2. Upload the lw-translation-check-for-polylang folder to wp-content/plugins, or install the ZIP, and activate it. There are no settings.

= How to use =

1. Go to Tools > Translation Check, or click "Open check" in the plugin list (administrators by default).
2. Choose a content type in "Content type". The number in brackets is the number of items that the scan covers.
3. Click "Scan all items" to read every batch into one list, with a progress bar and a Stop button. "Start scan" reads only the first 10 items; "Next batch" appends the next 10.
4. Review the findings: "Missing translation", "Not published", "No language", "Wrong-language link" or "Partly checked". Click a counter above the list to show one kind only, or type in "Search findings" (press "/" to jump there). Open an item with "Edit" to fix it.
5. For a missing translation, click "Create the translation in …" to open Polylang's editor for a new translation, or check the suggested items. If one is the lost translation, click "Link as translation" and confirm in the dialog.
6. "Download CSV" saves the findings shown as a spreadsheet file.
7. The overview "Translations per language" shows for each language how many translation groups are published, not yet published or missing there.

== Frequently Asked Questions ==

= Does the scan change anything? =

No. Only the "Link as translation" button changes data, and only after you confirm it in a dialog. It adds the suggested item to the
translation group through Polylang's API function `pll_save_post_translations()`. "Create the translation in …" only opens
Polylang's editor; nothing is saved until you save there.

= How do I undo a link? =

Open either item in the editor and remove the translation in the Polylang box (languages panel).

= Why is a page without translation reported? =

The report cannot know whether content is meant to exist in one language only. Treat each finding as a prompt to review.

= Can editors use the check? =

By default only users who can manage options (administrators) see Tools > Translation Check. A developer can change this
with the filter `mlpc_capability`, for example to `edit_others_posts`. Linking translations still needs permission to
edit both items.

= Can I open the check for one content type directly? =

Yes. Add `&mlpc_type=page` (or another content type name) to the address of the tools screen.

= Does it work without Polylang? =

The plugin activates, but the tools screen only shows a notice with a link to the next step until Polylang (free or Pro) is active with at least two languages. It does not
declare Polylang as a required plugin, because WordPress would then not accept Polylang Pro, which has its own slug.

= What does uninstalling remove? =

The plugin stores nothing. Removing the plugin files is sufficient. Translation links you created stay, because they
belong to Polylang.

== Screenshots ==

1. Tools > Translation Check after "Scan all items": legend, counters by kind, translations per language, and a missing translation with the buttons that open Polylang's editor and suggestions with the reasons for each.
2. Filtered to links that point to another language although a translation in the item's own language is published, with the link text, the address in the content and the address to use.
3. The confirmation dialog before two items are linked as translations of each other.

== Changelog ==

= 0.5.0 =
* "Scan all items" is available before the first batch; "Next batch" adds to the list instead of replacing it, so the list, the counters and the filter always match.
* Fixed: when a batch failed during "Scan all items", the result line claimed that all items were inspected. The error now stays visible, and "Next batch" retries the batch that failed.
* Clear messages for an expired session and for a server that does not answer within 60 seconds.
* Missing translations: a button per missing language opens Polylang's "add translation" screen. After linking a suggestion, the other suggestions for that language are disabled.
* Wrong-language links show the link text, so the link is easy to find in the editor. The address to use can be copied on sites without https as well, and per-language domains are supported.
* Findings can be downloaded as a CSV file (created in the browser) and searched by language and link text.
* The content type list shows the number of items; a content type without items says so.
* "View" link for published items; "Edit" and "Link as translation" name their item for screen readers.
* The progress bar is announced to assistive technology; the findings table has a caption; numbers and percentages follow the language of the admin.
* The confirmation dialog has a close button and closes on a click outside it.
* Status labels read "draft" instead of "a draft"; scheduled dates include the time.
* Polylang notice: a link to the plugin list or to the language settings, and the number of languages set up.
* "Open check" link in the plugin list. Filter `mlpc_capability` for the required capability.
* Linking rejects items in the trash.
* Layout works for right-to-left languages and in forced-colors mode.
* Count sentences use a form that translates without plural problems.
* Tested up to WordPress 7.2.

= 0.4.0 =
* Renamed to LW Translation Check for Polylang (slug and text domain lw-translation-check-for-polylang).
* The scan needs at least two Polylang languages; the notice says so.
* Suggestions for a missing translation are taken from the items closest to the publication date on both sides.
* "Scan all items" starts over at the first batch when the list does not hold all earlier batches, so the list and the counters match.
* Status lines and unpublished-translation findings are whole translatable sentences.
* Readme: usage instructions, tested up to WordPress 7.1.

= 0.3.2 =
* The confirmation dialog "Link as translation" fits narrow screens; it was wider than the screen on phones.
* The icons in "Start / restart scan", "Next batch" and the suggestion buttons sit on the text line.
* There is some space between the results table and the note below it.

= 0.3.1 =
* After the last batch the summary reads "All findings" instead of "Findings so far".

= 0.3.0 =
* "Scan all items" runs batch after batch into one list, with a progress bar of the items inspected and a Stop button; a scan without findings ends with a short confirmation.
* New overview "Translations per language": for each language a bar with the translation groups that are published, not yet published or missing there.
* The finding counters filter the list by kind, and a search field marks its hits (press "/" to search, Escape clears it).
* Links to the wrong language show the address in the content next to the translation to use, with its address and a button that copies it.
* Suggested translations show their score as a six-part meter, and each reason its points.
* No change to what is read or changed; the scan response carries the counts per language, the number of items and the link address in addition.

= 0.2.0 =
* Each finding has a badge for its kind; a legend above the scan explains the kinds, the scope is folded into a details section.
* Rows show the state of the whole translation group, one language code per site language: published, scheduled, draft or missing.
* Suggested translations are cards with the reasons as a check list and a "strong / likely / possible match" label.
* Wrong-language links name the published translation as a link instead of a bare address.
* Counters of the findings so far, a spinner while a batch loads, an empty state before the first scan and a success state for a batch without findings.
* On phones each row is a card with labels; the confirmation dialog shows both items side by side and keeps the keyboard on its buttons.

= 0.1.1 =
* Linking a translation asks for confirmation in a dialog of the page instead of a browser prompt.

= 0.1.0 =
* First version: translation gaps, unpublished translations, content without language, wrong-language links, and confirmed relinking of lost translations.

== Upgrade Notice ==

= 0.5.0 =
Fixes a wrong "all items inspected" line after a failed batch. Adds "create translation" buttons, link texts, CSV download and better keyboard and screen reader support. No data changes.
