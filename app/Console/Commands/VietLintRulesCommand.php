<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class VietLintRulesCommand extends Command
{
    protected $signature = 'vietlint:rules
        {keyword? : Lọc theo nhóm, mã hoặc tên quy tắc (vd: ssot, dup, multi-tenant, architecture, hygiene)}
        {--json : Xuất danh mục quy tắc dạng JSON}';

    protected $description = 'Hiển thị danh mục quy tắc kiến trúc & SSOT của VietLint';

    public function handle(): int
    {
        require_once base_path('tools/viet-lint/src/bootstrap.php');

        $keyword = $this->argument('keyword');
        $format = $this->option('json') ? 'json' : 'text';

        return \VietLint\Reporter::renderRules(
            format: $format,
            keyword: is_string($keyword) && $keyword !== '' ? $keyword : null,
        );
    }
}
