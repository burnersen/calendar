<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Core;

/**
 * The version lives only in the Git tag. The release build writes it into
 * this constant; a checkout from Git says "dev".
 */
final class Version
{
    public const VERSION = 'dev';
}
