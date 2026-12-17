#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once __DIR__.'/../src/RuleCatalog.php';
require_once __DIR__.'/../src/Tokenizer.php';
require_once __DIR__.'/../src/Scanner.php';
require_once __DIR__.'/../src/Rules/SsotRules.php';
require_once __DIR__.'/../src/Rules/MultiTenantRules.php';
require_once __DIR__.'/../src/Rules/ArchitectureRules.php';
require_once __DIR__.'/../src/Rules/HygieneRules.php';
require_once __DIR__.'/../src/Rules/DuplicateMethodDetector.php';
require_once __DIR__.'/../src/Linter.php';
require_once __DIR__.'/../src/Reporter.php';
require_once __DIR__.'/../src/Cli.php';

exit(\VietLint\Cli::run($argv));
