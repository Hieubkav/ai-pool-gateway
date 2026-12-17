<?php

declare(strict_types=1);

require_once __DIR__.'/RuleCatalog.php';
require_once __DIR__.'/Tokenizer.php';
require_once __DIR__.'/Scanner.php';
require_once __DIR__.'/Rules/SsotRules.php';
require_once __DIR__.'/Rules/MultiTenantRules.php';
require_once __DIR__.'/Rules/ArchitectureRules.php';
require_once __DIR__.'/Rules/HygieneRules.php';
require_once __DIR__.'/Rules/DuplicateMethodDetector.php';
require_once __DIR__.'/Linter.php';
require_once __DIR__.'/Reporter.php';
require_once __DIR__.'/Cli.php';
