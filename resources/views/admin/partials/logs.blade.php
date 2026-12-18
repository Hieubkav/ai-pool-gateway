@php
    $logRange = $logRange ?? 'all';
    $logDateFrom = $logDateFrom ?? '';
    $logDateTo = $logDateTo ?? '';
    $hasActiveFilter = $logSearch !== ''
        || $logStatus !== 'all'
        || $logRange !== 'all'
        || $logDateFrom !== ''
        || $logDateTo !== '';
    $quickRanges = [
        'all' => 'Tất cả',
        '1h' => '1 giờ gần nhất',
        '1d' => '1 ngày gần nhất',
        '7d' => '1 tuần gần nhất',
        '30d' => '1 tháng gần nhất',
        '1y' => '1 năm gần nhất',
    ];
@endphp

<section class="card" id="logs-section">
    <form method="GET" action="{{ route('admin.dashboard') }}" id="log-filter-form">
        <input type="hidden" name="tab" value="logs">

        <div class="log-card-head">
            <div class="log-head-title">
                <h2>Lịch sử hội thoại</h2>
                <span class="log-count-pill num">{{ number_format($recentLogs->total()) }}</span>
                @if ($hasActiveFilter)
                    <a href="{{ route('admin.dashboard', ['tab' => 'logs']) }}" class="log-clear-link">✕ Xóa lọc</a>
                @endif
            </div>

            @if ($recentLogs->total() > 0 || $hasActiveFilter)
                <div class="log-head-time">
                    <select
                        name="range"
                        id="log-range-select"
                        class="log-ctrl log-range-select"
                        aria-label="Lọc nhanh theo khoảng thời gian"
                        onchange="var f=this.form; if(f){ var df=f.querySelector('[name=date_from]'); var dt=f.querySelector('[name=date_to]'); if(df) df.value=''; if(dt) dt.value=''; f.submit(); }"
                    >
                        @if ($logRange === 'custom')
                            <option value="custom" selected>Theo ngày chọn</option>
                        @endif
                        @foreach ($quickRanges as $rangeKey => $rangeLabel)
                            <option value="{{ $rangeKey }}" @selected($logRange === $rangeKey)>{{ $rangeLabel }}</option>
                        @endforeach
                    </select>

                    <div class="log-date-pill" aria-label="Lọc theo ngày (GMT+7)">
                        <input
                            type="date"
                            name="date_from"
                            value="{{ $logDateFrom }}"
                            class="log-date-bare num"
                            aria-label="Từ ngày"
                            title="Từ ngày (giờ VN GMT+7)"
                        >
                        <span class="log-date-sep" aria-hidden="true">→</span>
                        <input
                            type="date"
                            name="date_to"
                            value="{{ $logDateTo }}"
                            class="log-date-bare num"
                            aria-label="Đến ngày"
                            title="Đến ngày (giờ VN GMT+7)"
                        >
                    </div>
                </div>
            @endif
        </div>

        @if ($recentLogs->total() > 0 || $hasActiveFilter)
            <div class="log-toolbar-strip">
                <div class="log-search-wrap">
                    <svg class="log-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input
                        type="text"
                        name="q"
                        value="{{ $logSearch }}"
                        class="log-ctrl log-filter-search"
                        placeholder="Tìm hỏi/đáp, key, nguồn..."
                    >
                </div>

                <select name="status" class="log-ctrl log-filter-select" aria-label="Lọc trạng thái" onchange="this.form.submit()">
                    <option value="all" @selected($logStatus === 'all')>Mọi trạng thái</option>
                    <option value="200" @selected($logStatus === '200')>200 OK</option>
                    <option value="error" @selected($logStatus === 'error')>Lỗi (!= 200)</option>
                </select>

                <select name="per_page" class="log-ctrl log-filter-select" aria-label="Số dòng mỗi trang" onchange="this.form.submit()">
                    <option value="25" @selected($logPerPage === '25')>25 / trang</option>
                    <option value="50" @selected($logPerPage === '50')>50 / trang</option>
                    <option value="100" @selected($logPerPage === '100')>100 / trang</option>
                    <option value="all" @selected($logPerPage === 'all')>Tất cả (max 500)</option>
                </select>

                <button type="submit" class="btn btn-primary log-submit-btn">Lọc</button>
            </div>
        @endif
    </form>

    @if ($recentLogs->isEmpty())
        <div class="empty">
            <div class="empty-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
            </div>
            <h3>{{ $hasActiveFilter ? 'Không tìm thấy log khớp bộ lọc' : 'Chưa có nhật ký request nào' }}</h3>
            <p>{{ $hasActiveFilter ? 'Thử xóa từ khóa hoặc đổi trạng thái lọc.' : 'Mở trang /demo gửi thử một câu hỏi để xem log hiển thị tại đây.' }}</p>
            @if ($hasActiveFilter)
                <a href="{{ route('admin.dashboard', ['tab' => 'logs']) }}" class="btn btn-secondary btn-sm">Xóa bộ lọc</a>
            @else
                <a href="{{ route('demo') }}" target="_blank" class="btn btn-secondary btn-sm">Mở trang /demo ↗</a>
            @endif
        </div>
    @else
        <div class="table-wrap">
            <table class="logs-table">
                <thead>
                    <tr>
                        <th class="log-col-meta">Thời gian · Nhánh</th>
                        <th>Hội thoại (Hỏi → Đáp)</th>
                        <th class="th-num log-col-perf">Độ trễ · Tok</th>
                        <th class="th-num log-col-act">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recentLogs as $log)
                        @php
                            $promptPreview = $log->latestUserPrompt();
                            $replyPreview = $log->replyPreview();
                            $satek = $log->parsedSatekResponse();
                            $sourceLabel = $log->widgetClient ? $log->widgetClient->name : ($log->token_name ?? 'API');
                            $keyLabel = (string) ($log->cf_key_label ?? '');
                            $isFastPath = $keyLabel !== '' && (
                                str_starts_with($keyLabel, 'shield:')
                                || str_starts_with($keyLabel, 'cache:')
                                || str_starts_with($keyLabel, 'router:')
                            );
                            $isLunaLog = str_starts_with(strtoupper($keyLabel), 'LUNA')
                                || ($log->model && str_contains(strtolower((string) $log->model), 'luna'));
                            $providerTag = $isFastPath
                                ? '0-TOK'
                                : ($isLunaLog
                                    ? 'LUNA'
                                    : ($log->model && ! str_starts_with($log->model, '@cf/') ? 'GROQ' : ($keyLabel !== '' ? 'CF' : '')));
                            $shortBranch = $isFastPath
                                ? \Illuminate\Support\Str::after($keyLabel, ':')
                                : ($keyLabel !== '' ? $keyLabel : '—');
                            $isErrorRow = (int) $log->status_code !== 200;
                            $durationMs = (int) $log->duration_ms;
                            $msClass = $isErrorRow
                                ? 'log-ms-err'
                                : ($durationMs < 100 ? 'log-ms-fast' : ($durationMs >= 5000 ? 'log-ms-slow' : ''));
                            $logPayload = [
                                'id' => $log->id,
                                'time_vn' => $log->created_at?->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s'),
                                'source' => $log->widgetClient ? ('CDN: '.$log->widgetClient->name) : ('API: '.($log->token_name ?? '—')),
                                'cf_key' => $log->cf_key_label ?? '—',
                                'model' => $log->model,
                                'status_code' => $log->status_code,
                                'prompt_tokens' => $log->prompt_tokens,
                                'completion_tokens' => $log->completion_tokens,
                                'total_tokens' => $log->total_tokens,
                                'neurons' => $log->neurons,
                                'duration_ms' => $log->duration_ms,
                                'messages' => $log->request_messages ?? [],
                                'response_text' => $log->response_text,
                                'satek' => $satek,
                                'reasoning_text' => $log->reasoning_text,
                                'pipeline_trace' => $log->pipeline_trace,
                                'error_message' => $log->error_message,
                            ];
                        @endphp
                        <tr class="is-row-clickable {{ $isErrorRow ? 'is-row-err' : '' }}" onclick="openLogModal(@js($logPayload))">
                            <td class="log-col-meta">
                                <div class="log-meta-top num" title="{{ $log->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }} · {{ $sourceLabel }}">
                                    <span>{{ $log->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m H:i') }}</span>
                                    <span class="log-meta-src">· {{ $sourceLabel }}</span>
                                </div>
                                <div class="log-meta-sub">
                                    @if ($isErrorRow)
                                        <span class="log-badge log-badge-err num">✕ {{ $log->status_code }}</span>
                                    @elseif ($isFastPath)
                                        <span class="log-badge log-badge-ok">⚡ 0đ</span>
                                    @elseif ($providerTag === 'LUNA')
                                        <span class="log-badge log-badge-luna">◆ Luna</span>
                                    @elseif ($providerTag === 'GROQ')
                                        <span class="log-badge log-badge-groq">● Groq</span>
                                    @elseif ($providerTag === 'CF')
                                        <span class="log-badge log-badge-cf">☁ CF</span>
                                    @endif
                                    <span class="log-meta-key mono" title="{{ $keyLabel }}">{{ $shortBranch }}</span>
                                </div>
                            </td>
                            <td style="min-width:0;">
                                <div class="log-preview">
                                    <div class="log-line-top">
                                        @if ($promptPreview !== '')
                                            <div class="log-q" title="{{ $promptPreview }}">{{ $promptPreview }}</div>
                                        @else
                                            <div class="log-q" style="color:var(--grey-400);font-weight:400;">(Không có câu hỏi)</div>
                                        @endif
                                        @if ($satek !== null && (($satek['name'] ?? null) || ($satek['phone'] ?? null)))
                                            <span class="log-badge log-badge-lead" title="Khách để lại thông tin">Lead: {{ collect([$satek['name'], $satek['phone']])->filter()->implode(' · ') }}</span>
                                        @endif
                                    </div>
                                    <div class="log-line-sub">
                                        @if ($replyPreview !== '')
                                            <div class="log-a" title="{{ $replyPreview }}"><span class="log-reply-arrow" aria-hidden="true">↳</span>{{ $replyPreview }}</div>
                                        @elseif ($log->error_message)
                                            <div class="log-err-line"><span class="log-reply-arrow" aria-hidden="true">↳</span>Lỗi: {{ $log->error_message }}</div>
                                        @else
                                            <div class="log-a"><span class="log-reply-arrow" aria-hidden="true">↳</span>(Log cũ chưa lưu nội dung)</div>
                                        @endif
                                        @if ($satek !== null && ($satek['summary'] ?? null))
                                            <span class="log-inline-summary" title="{{ $satek['summary'] }}">· Summary: {{ \Illuminate\Support\Str::limit($satek['summary'], 56) }}</span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="td-num log-col-perf">
                                <div class="log-ms {{ $msClass }}">{{ number_format($durationMs) }} ms</div>
                                <div class="log-tok-sub">
                                    @if ($log->total_tokens)
                                        {{ number_format($log->total_tokens) }} tok
                                    @else
                                        0 tok
                                    @endif
                                    @if ($log->neurons !== null && (float) $log->neurons > 0)
                                        · {{ number_format($log->neurons, 2) }} n
                                    @endif
                                </div>
                            </td>
                            <td class="td-num log-col-act">
                                <button
                                    type="button"
                                    class="log-read-btn"
                                    onclick="event.stopPropagation(); openLogModal(@js($logPayload))"
                                >Đọc</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($recentLogs->hasPages())
            <div class="pager">
                <span class="num">Đang xem {{ $recentLogs->firstItem() }}–{{ $recentLogs->lastItem() }} / {{ number_format($recentLogs->total()) }} dòng</span>
                <div class="actions">
                    @if ($recentLogs->onFirstPage())
                        <span class="btn btn-secondary btn-sm" style="opacity:0.45;pointer-events:none">← Trước</span>
                    @else
                        <a class="btn btn-secondary btn-sm" href="{{ $recentLogs->previousPageUrl() }}">← Trước</a>
                    @endif
                    @if ($recentLogs->hasMorePages())
                        <a class="btn btn-secondary btn-sm" href="{{ $recentLogs->nextPageUrl() }}">Sau →</a>
                    @else
                        <span class="btn btn-secondary btn-sm" style="opacity:0.45;pointer-events:none">Sau →</span>
                    @endif
                </div>
            </div>
        @endif
    @endif
</section>
