<?php

declare(strict_types=1);

use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\Web\TerminyGameconu;

// Harmonogram ročníku, do textu stránky se vkládá jako `(widget:terminy)` (Praktické informace).

echo TerminyGameconu::zNastaveni(SystemoveNastaveni::zGlobals())->getHtml();
