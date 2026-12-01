<?php

namespace App\Support;

/**
 * The "More" menu at the end of a table row: the few actions used most stay as buttons, everything else
 * goes in a small dropdown, so a row is one tidy line instead of up to eight coloured buttons.
 *
 * Returns raw HTML for a table cell (type 'raw_html'). The menu is positioned with `position: fixed`
 * from the button's place, because the tables sit in a scrolling box that would clip an absolute menu.
 * Alpine (shipped with Livewire) does the opening and closing.
 */
final class RowMenu
{
    /** One of the visible row buttons (primary = solid blue, soft = light blue), styled inline like the menu button. */
    public static function button(string $label, string $href, string $variant = 'soft', bool $disabled = false): string
    {
        $look = $variant === 'primary'
            ? 'background:#5d87ff;color:#fff'
            : 'background:#e3ebff;color:#3b5bdb';
        $extra = $disabled ? ';opacity:.5;pointer-events:none' : '';

        return "<a href='" . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . "' style='display:inline-flex;align-items:center;flex:0 0 auto;white-space:nowrap;padding:.5rem .9rem;border-radius:.5rem;font-size:.875rem;font-weight:600;line-height:1.25;text-decoration:none;{$look}{$extra}'>"
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>';
    }

    /**
     * @param  string  $buttonsHtml  the always-visible buttons, already escaped HTML
     * @param  list<array{label: string, href?: string, attrs?: string, danger?: bool}>  $items  label is plain text;
     *         href is a URL (escaped here); attrs is trusted extra attributes, e.g. wire:click.prevent="…"
     */
    public static function html(string $buttonsHtml, array $items, string $label = 'More'): string
    {
        $menu = '';
        foreach ($items as $item) {
            if (($item['label'] ?? '') === '-') {
                $menu .= "<div style='height:1px;margin:.3rem .4rem;background:#e5e7eb'></div>";

                continue;
            }

            $danger = (bool) ($item['danger'] ?? false);
            $hover = $danger ? '#fef2f2' : '#f3f4f6';
            $color = $danger ? '#b91c1c' : '#1f2937';
            $href = htmlspecialchars((string) ($item['href'] ?? '#'), ENT_QUOTES, 'UTF-8');
            $itemLabel = htmlspecialchars((string) $item['label'], ENT_QUOTES, 'UTF-8');
            $attrs = (string) ($item['attrs'] ?? '');

            $menu .= "<a href='{$href}' {$attrs} style='display:block;padding:.45rem .75rem;border-radius:.4rem;font-size:.85rem;color:{$color};text-decoration:none;white-space:nowrap'"
                . " onmouseover=\"this.style.background='{$hover}'\" onmouseout=\"this.style.background=''\">{$itemLabel}</a>";
        }

        return "<div style='display:flex;align-items:center;justify-content:flex-end;gap:.4rem;flex-wrap:nowrap'>"
            . $buttonsHtml
            . "<div x-data=\"{ open: false, top: 0, right: 0 }\" @click.outside=\"open = false\" @scroll.window=\"open = false\" @keydown.escape.window=\"open = false\" style='position:relative'>"
            . "<button type='button' aria-haspopup='true' :aria-expanded=\"open\""
            . " style='display:inline-flex;align-items:center;flex:0 0 auto;white-space:nowrap;padding:.5rem .9rem;border-radius:.5rem;border:0;background:#ecf2ff;color:#4a6fe0;font-size:.875rem;font-weight:600;line-height:1.25;cursor:pointer'"
            . " @click=\"open = ! open; if (open) { const r = \$el.getBoundingClientRect(); top = r.bottom + 4; right = window.innerWidth - r.right }\">" . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . " &#9662;</button>"
            . "<div x-show=\"open\" x-cloak x-transition.opacity.duration.100ms"
            // Object form on purpose: a string would replace the whole style attribute (box, border, shadow).
            . " :style=\"{ position: 'fixed', zIndex: 60, top: top + 'px', right: right + 'px' }\""
            . " style='display:none;min-width:13rem;padding:.3rem;background:#fff;border:1px solid #e5e7eb;border-radius:.65rem;box-shadow:0 10px 28px rgba(0,0,0,.14)'>"
            . $menu
            . '</div></div></div>';
    }
}
