<?php

namespace WeDevs\Dokan\Admin\ProPreview;

/**
 * The icons a campaign can show on the Pro previews.
 *
 * The dokan.co feed only sends names; every shape ships here. A new set needs a release, a new
 * campaign with an existing set does not.
 *
 * The burst, lantern and pumpkin are our own. The other shapes are from Lucide (https://lucide.dev):
 *
 * ISC License
 *
 * Copyright (c) for portions of Lucide are held by Cole Bemis 2013-2023 as part of Feather (MIT). All other copyright (c) for Lucide are held by Lucide Contributors 2025.
 *
 * Permission to use, copy, modify, and/or distribute this software for any
 * purpose with or without fee is hereby granted, provided that the above
 * copyright notice and this permission notice appear in all copies.
 *
 * THE SOFTWARE IS PROVIDED "AS IS" AND THE AUTHOR DISCLAIMS ALL WARRANTIES
 * WITH REGARD TO THIS SOFTWARE INCLUDING ALL IMPLIED WARRANTIES OF
 * MERCHANTABILITY AND FITNESS. IN NO EVENT SHALL THE AUTHOR BE LIABLE FOR
 * ANY SPECIAL, DIRECT, INDIRECT, OR CONSEQUENTIAL DAMAGES OR ANY DAMAGES
 * WHATSOEVER RESULTING FROM LOSS OF USE, DATA OR PROFITS, WHETHER IN AN
 * ACTION OF CONTRACT, NEGLIGENCE OR OTHER TORTIOUS ACTION, ARISING OUT OF
 * OR IN CONNECTION WITH THE USE OR PERFORMANCE OF THIS SOFTWARE.
 *
 * ---
 *
 * The MIT License (MIT) (for portions derived from Feather)
 *
 * Copyright (c) 2013-2023 Cole Bemis
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 *
 * @since DOKAN_SINCE
 */
class CampaignIcons {

    /**
     * How many icons one campaign can show.
     *
     * @since DOKAN_SINCE
     *
     * @var int
     */
    protected const LIMIT = 4;

    /**
     * Ready sets. A campaign sends one of these names, or its own list of icon names.
     *
     * @since DOKAN_SINCE
     *
     * @var array<string, string[]>
     */
    protected const SETS = [
        'newyear'     => [ 'burst', 'party', 'star' ],
        'flash'       => [ 'bolt', 'flame', 'clock' ],
        'superbowl'   => [ 'trophy', 'star', 'tag' ],
        'eid'         => [ 'moon', 'lantern', 'gift' ],
        'anniversary' => [ 'cake', 'party', 'gift' ],
        'spring'      => [ 'flower', 'sun', 'tag' ],
        'wordpress'   => [ 'cake', 'heart', 'party' ],
        'summer'      => [ 'sun', 'palm', 'tag' ],
        'lifetime'    => [ 'infinity', 'star', 'gift' ],
        'launch'      => [ 'rocket', 'burst', 'star' ],
        'halloween'   => [ 'pumpkin', 'ghost', 'moon' ],
        'blackfriday' => [ 'percent', 'bolt', 'tag' ],
        'cybermonday' => [ 'cart', 'bolt', 'percent' ],
        'christmas'   => [ 'tree', 'candy', 'bell' ],
        'holiday'     => [ 'snowflake', 'gift', 'bell' ],
    ];

    /**
     * How each icon moves.
     *
     * @since DOKAN_SINCE
     *
     * @var array<string, string>
     */
    protected const MOVES = [
        'burst'     => 'ray',
        'lantern'   => 'swing',
        'bell'      => 'swing',
        'tag'       => 'swing',
        'candy'     => 'swing',
        'palm'      => 'swing',
        'gift'      => 'shake',
        'party'     => 'shake',
        'pumpkin'   => 'shake',
        'trophy'    => 'shake',
        'clock'     => 'shake',
        'percent'   => 'shake',
        'tree'      => 'shake',
        'flower'    => 'shake',
        'cart'      => 'slide',
        'rocket'    => 'fly',
        'ghost'     => 'fly',
        'cake'      => 'fly',
        'heart'     => 'beat',
        'star'      => 'spin',
        'sun'       => 'spin',
        'snowflake' => 'spin',
        'bolt'      => 'flash',
        'flame'     => 'flash',
        'moon'      => 'swing',
        'infinity'  => 'beat',
    ];

    /**
     * The SVG paths of each icon, on a 24 by 24 grid.
     *
     * @since DOKAN_SINCE
     *
     * @var array<string, string[]>
     */
    protected const ICONS = [
        'burst' => [
            'M12 8L12 2',
            'M14.8 9.2L18 6',
            'M16 12L22 12',
            'M14.8 14.8L18 18',
            'M12 16L12 22',
            'M9.2 14.8L6 18',
            'M8 12L2 12',
            'M9.2 9.2L6 6',
        ],
        'tag' => [
            'M12.6 2.6A2 2 0 0 0 11.2 2H4a2 2 0 0 0-2 2v7.2a2 2 0 0 0 .6 1.4l8.7 8.7a2.4 2.4 0 0 0 3.4 0l6.6-6.6a2.4 2.4 0 0 0 0-3.4zM7.5 7.5h.01',
        ],
        'gift' => [
            'M4 8h16a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1zM12 8v13M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5',
        ],
        'percent' => [
            'M19 5 5 19M9 6.5a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0zM20 17.5a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0z',
        ],
        'clock' => [
            'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0zM12 6v6l4 2',
        ],
        'party' => [
            'M5.8 11.3 2 22l10.7-3.79',
            'M4 3h.01',
            'M22 8h.01',
            'M15 2h.01',
            'M22 20h.01',
            'm22 2-2.24.75a2.9 2.9 0 0 0-1.96 3.12c.1.86-.57 1.63-1.45 1.63h-.38c-.86 0-1.6.6-1.76 1.44L14 10',
            'm22 13-.82-.33c-.86-.34-1.82.2-1.98 1.11c-.11.7-.72 1.22-1.43 1.22H17',
            'm11 2 .33.82c.34.86-.2 1.82-1.11 1.98C9.52 4.9 9 5.52 9 6.23V7',
            'M11 13c1.93 1.93 2.83 4.17 2 5-.83.83-3.07-.07-5-2-1.93-1.93-2.83-4.17-2-5 .83-.83 3.07.07 5 2Z',
        ],
        'star' => [
            'M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z',
        ],
        'bolt' => [
            'M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z',
        ],
        'flame' => [
            'M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z',
        ],
        'trophy' => [
            'M10 14.66v1.626a2 2 0 0 1-.976 1.696A5 5 0 0 0 7 21.978',
            'M14 14.66v1.626a2 2 0 0 0 .976 1.696A5 5 0 0 1 17 21.978',
            'M18 9h1.5a1 1 0 0 0 0-5H18',
            'M4 22h16',
            'M6 9a6 6 0 0 0 12 0V3a1 1 0 0 0-1-1H7a1 1 0 0 0-1 1z',
            'M6 9H4.5a1 1 0 0 1 0-5H6',
        ],
        'heart' => [
            'M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5',
        ],
        'cake' => [
            'M20 21v-8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8',
            'M4 16s.5-1 2-1 2.5 2 4 2 2.5-2 4-2 2.5 2 4 2 2-1 2-1',
            'M2 21h20',
            'M7 8v3',
            'M12 8v3',
            'M17 8v3',
            'M7 4h.01',
            'M12 4h.01',
            'M17 4h.01',
        ],
        'moon' => [
            'M18 5h4',
            'M20 3v4',
            'M20.985 12.486a9 9 0 1 1-9.473-9.472c.405-.022.617.46.402.803a6 6 0 0 0 8.268 8.268c.344-.215.825-.004.803.401',
        ],
        'flower' => [
            'M12 5a3 3 0 1 1 3 3m-3-3a3 3 0 1 0-3 3m3-3v1M9 8a3 3 0 1 0 3 3M9 8h1m5 0a3 3 0 1 1-3 3m3-3h-1m-2 3v-1',
            'M10 8a2 2 0 1 0 4 0a2 2 0 1 0 -4 0',
            'M12 10v12',
            'M12 22c4.2 0 7-1.667 7-5-4.2 0-7 1.667-7 5Z',
            'M12 22c-4.2 0-7-1.667-7-5 4.2 0 7 1.667 7 5Z',
        ],
        'sun' => [
            'M8 12a4 4 0 1 0 8 0a4 4 0 1 0 -8 0',
            'M12 2v2',
            'M12 20v2',
            'm4.93 4.93 1.41 1.41',
            'm17.66 17.66 1.41 1.41',
            'M2 12h2',
            'M20 12h2',
            'm6.34 17.66-1.41 1.41',
            'm19.07 4.93-1.41 1.41',
        ],
        'palm' => [
            'M13 8c0-2.76-2.46-5-5.5-5S2 5.24 2 8h2l1-1 1 1h4',
            'M13 7.14A5.82 5.82 0 0 1 16.5 6c3.04 0 5.5 2.24 5.5 5h-3l-1-1-1 1h-3',
            'M5.89 9.71c-2.15 2.15-2.3 5.47-.35 7.43l4.24-4.25.7-.7.71-.71 2.12-2.12c-1.95-1.96-5.27-1.8-7.42.35',
            'M11 15.5c.5 2.5-.17 4.5-1 6.5h4c2-5.5-.5-12-1-14',
        ],
        'infinity' => [
            'M6 16c5 0 7-8 12-8a4 4 0 0 1 0 8c-5 0-7-8-12-8a4 4 0 1 0 0 8',
        ],
        'rocket' => [
            'M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z',
            'm12 15-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z',
            'M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0',
            'M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5',
        ],
        'ghost' => [
            'M9 10h.01',
            'M15 10h.01',
            'M12 2a8 8 0 0 0-8 8v12l3-3 2.5 2.5L12 19l2.5 2.5L17 19l3 3V10a8 8 0 0 0-8-8z',
        ],
        'cart' => [
            'M7 21a1 1 0 1 0 2 0a1 1 0 1 0 -2 0',
            'M18 21a1 1 0 1 0 2 0a1 1 0 1 0 -2 0',
            'M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12',
        ],
        'tree' => [
            'm17 14 3 3.3a1 1 0 0 1-.7 1.7H4.7a1 1 0 0 1-.7-1.7L7 14h-.3a1 1 0 0 1-.7-1.7L9 9h-.2A1 1 0 0 1 8 7.3L12 3l4 4.3a1 1 0 0 1-.8 1.7H15l3 3.3a1 1 0 0 1-.7 1.7H17Z',
            'M12 22v-3',
        ],
        'candy' => [
            'M5.7 21a2 2 0 0 1-3.5-2l8.6-14a6 6 0 0 1 10.4 6 2 2 0 1 1-3.464-2 2 2 0 1 0-3.464-2Z',
            'M17.75 7 15 2.1',
            'M10.9 4.8 13 9',
            'm7.9 9.7 2 4.4',
            'M4.9 14.7 7 18.9',
        ],
        'bell' => [
            'M10.268 21a2 2 0 0 0 3.464 0',
            'M3.262 15.326A1 1 0 0 0 4 17h16a1 1 0 0 0 .74-1.673C19.41 13.956 18 12.499 18 8A6 6 0 0 0 6 8c0 4.499-1.411 5.956-2.738 7.326',
        ],
        'snowflake' => [
            'm10 20-1.25-2.5L6 18',
            'M10 4 8.75 6.5 6 6',
            'm14 20 1.25-2.5L18 18',
            'm14 4 1.25 2.5L18 6',
            'm17 21-3-6h-4',
            'm17 3-3 6 1.5 3',
            'M2 12h6.5L10 9',
            'm20 10-1.5 2 1.5 2',
            'M22 12h-6.5L14 15',
            'm4 10 1.5 2L4 14',
            'm7 21 3-6-1.5-3',
            'm7 3 3 6h4',
        ],
        'lantern' => [
            'M12 2v2',
            'M8.5 7a3.5 3 0 0 1 7 0z',
            'M8.5 7 6 11v5l2.5 3h7l2.5-3v-5l-2.5-4',
            'M9 22h6M12 19v3',
            'M12 10.5c1.4 1.7 1.4 3.3 0 5-1.4-1.7-1.4-3.3 0-5z',
        ],
        'pumpkin' => [
            'M12 7c-1.2-.9-2.6-1-4-.6C4.6 7.3 2.5 10 2.5 13.5c0 4 2.6 7 6 7 1.3 0 2.4-.4 3.5-1 1.1.6 2.2 1 3.5 1 3.4 0 6-3 6-7 0-3.5-2.1-6.2-5.5-7.1-1.4-.4-2.8-.3-4 .6z',
            'M12 7c0-2 .8-3.5 2.5-4',
            'M8 11.5l1.2 1.8H6.8z',
            'M16 11.5l1.2 1.8h-2.4z',
            'M8 16.5c2.5 1.5 5.5 1.5 8 0',
        ],
    ];

    /**
     * The icons for the names a campaign sent: a set name, an icon name, or a list of either. Unknown names are skipped.
     *
     * @since DOKAN_SINCE
     *
     * @param string[] $names Set or icon names from the feed.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function resolve( array $names ): array {
        $icons = [];

        foreach ( $names as $name ) {
            foreach ( self::SETS[ $name ] ?? [ $name ] as $icon ) {
                if ( isset( self::ICONS[ $icon ] ) && ! isset( $icons[ $icon ] ) ) {
                    $icons[ $icon ] = [
                        'name'  => $icon,
                        'move'  => self::MOVES[ $icon ] ?? '',
                        'paths' => self::ICONS[ $icon ],
                    ];
                }
            }
        }

        return array_slice( array_values( $icons ), 0, self::LIMIT );
    }
}
