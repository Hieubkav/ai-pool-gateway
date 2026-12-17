<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class VietLintCheckCommand extends Command
{
    protected $signature = 'vietlint:check
        {path? : Đường dẫn thư mục hoặc tệp PHP cần quét}
        {--preset=ci : Bộ lọc mức độ (ci, strict, migration)}
        {--staged : Chỉ quét các tệp PHP đang staged trong git}
        {--changed : Chỉ quét các tệp PHP đã thay đổi so với HEAD}
        {--group= : Chỉ quét 1 nhóm (ssot, dup, multi-tenant, architecture, hygiene, metrics)}
        {--rule= : Chỉ quét 1 quy tắc cụ thể (vd: RULE-SSOT-001)}
        {--max=50 : Giới hạn số vi phạm hiển thị (hoặc all)}
        {--format=text : Định dạng xuất (text hoặc json)}
        {--report= : Lưu báo cáo chi tiết ra file JSON}';

    protected $description = 'Quét kiểm tra kiến trúc, SSOT F0–F8 và quy chuẩn Multi-Tenant bằng VietLint';

    public function handle(): int
    {
        require_once base_path('tools/viet-lint/src/bootstrap.php');

        $argv = ['vietlint', 'check'];

        $path = $this->argument('path');
        if (is_string($path) && $path !== '') {
            $argv[] = '--path='.$path;
        }

        foreach (['preset', 'group', 'rule', 'max', 'format', 'report'] as $opt) {
            $val = $this->option($opt);
            if (is_string($val) && $val !== '') {
                $argv[] = "--{$opt}={$val}";
            }
        }

        if ($this->option('staged')) {
            $argv[] = '--staged';
        }
        if ($this->option('changed')) {
            $argv[] = '--changed';
        }

        $prevCwd = getcwd();
        chdir(base_path());
        try {
            return \VietLint\Cli::run($argv);
        } finally {
            if (is_string($prevCwd) && $prevCwd !== '') {
                @chdir($prevCwd);
            }
        }
    }
}
