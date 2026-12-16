<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Web;

/**
 * Launch screens for the app on the iPhone and iPad home screen. Without
 * them iOS shows a white screen while the app starts, which gives away
 * that it is a web page. They are plain, in the colour of the app's
 * background, like the launch screen of a native app.
 *
 * The PNGs live in public/splash (outside assets/, so the service worker
 * does not download them with every update; iOS reads them once when the
 * app is added to the home screen). Made by tools/make-splash.php.
 */
final class Splash
{
    /** Background of the app (design "Papier"), light and dark. */
    public const COLORS = ['light' => '#efe8dc', 'dark' => '#141210'];

    /**
     * Screen sizes in CSS pixels (portrait) and pixel ratio.
     *
     * @var list<array{int, int, int, bool}> width, height, ratio, tablet (also landscape)
     */
    public const DEVICES = [
        [440, 956, 3, false], // iPhone 16/17 Pro Max
        [420, 912, 3, false], // iPhone Air
        [402, 874, 3, false], // iPhone 16/17 Pro, 17
        [430, 932, 3, false], // iPhone 14 Pro Max, 15 Plus/Pro Max, 16 Plus
        [393, 852, 3, false], // iPhone 14 Pro, 15, 15 Pro, 16
        [428, 926, 3, false], // iPhone 12/13 Pro Max, 14 Plus
        [390, 844, 3, false], // iPhone 12, 13, 14, 16e
        [375, 812, 3, false], // iPhone X, XS, 11 Pro, 12/13 mini
        [414, 896, 3, false], // iPhone XS Max, 11 Pro Max
        [414, 896, 2, false], // iPhone XR, 11
        [414, 736, 3, false], // iPhone 6-8 Plus
        [375, 667, 2, false], // iPhone 6-8, SE 2/3
        [320, 568, 2, false], // iPhone SE 1
        [1032, 1376, 2, true], // iPad Pro 13 (M4)
        [1024, 1366, 2, true], // iPad Pro 12.9, iPad Air 13
        [834, 1210, 2, true], // iPad Pro 11 (M4)
        [834, 1194, 2, true], // iPad Pro 11, iPad Air 11
        [820, 1180, 2, true], // iPad Air 10.9, iPad 10/11
        [834, 1112, 2, true], // iPad Air 10.5
        [810, 1080, 2, true], // iPad 10.2
        [768, 1024, 2, true], // iPad 9.7, iPad mini 5
        [744, 1133, 2, true], // iPad mini 6/7
    ];

    /**
     * All launch screens: file name (in public/splash), pixel size and media query.
     *
     * @return list<array{file: string, w: int, h: int, theme: string, media: string}>
     */
    public static function all(): array
    {
        $out = [];
        foreach (self::DEVICES as [$w, $h, $r, $tablet]) {
            $turns = $tablet ? ['portrait', 'landscape'] : ['portrait'];
            foreach ($turns as $o) {
                foreach (array_keys(self::COLORS) as $theme) {
                    [$pw, $ph] = $o === 'portrait' ? [$w * $r, $h * $r] : [$h * $r, $w * $r];
                    $out[] = [
                        'file' => $pw . 'x' . $ph . '-' . $theme . '.png',
                        'w' => $pw,
                        'h' => $ph,
                        'theme' => $theme,
                        'media' => sprintf(
                            '(device-width: %dpx) and (device-height: %dpx) and (-webkit-device-pixel-ratio: %d) and (orientation: %s) and (prefers-color-scheme: %s)',
                            $w,
                            $h,
                            $r,
                            $o,
                            $theme
                        ),
                    ];
                }
            }
        }
        return $out;
    }
}
