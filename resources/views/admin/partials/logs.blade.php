@php
    $hasActiveFilter = $logSearch !== '' || $logStatus !== 'all';
@endphp

<section class="card" id="logs-section">
    <div class="card-head">
        <div>
            <h2>Nhật ký Request ({{ number_format($recentLogs->total()) }})</h2>
            <p class="card-sub">Bấm vào bất kỳ dòng nào để đọc đầy đủ prompt, câu trả lời và chẩn đoán RAG.</p>
        </div>

        @if ($recentLogs->total() > 0 || $hasActiveFilter)
            <form method="GET" action="{{ route('admin.dashboard') }}" class="log-filter-bar">
                <input type="hidden" name="tab" value="logs">
                <input
                    type="text"
                    name="q"
                    value="{{ $logSearch }}"
                    class="input-well"
                    placeholder="Tìm hỏi/đáp, key, nguồn..."
                    style="width:210px;padding:6px 10px;font-size:13px;"
                >
                <select name="status" class="input-well" style="width:auto;padding:6px 10px;font-size:13px;" aria-label="Lọc trạng thái">
                    <option value="all" @selected($logStatus === 'all')>Tất cả</option>
                    <option value="200" @selected($logStatus === '200')>200 OK</option>
                    <option value="error" @selected($logStatus === 'error')>Lỗi (!= 200)</option>
                </select>
                <select name="per_page" class="input-well" style="width:auto;padding:6px 10px;font-size:13px;" aria-label="Số dòng mỗi trang">
                    <option value="25" @selected($logPerPage === '25')>25 / trang</option>
                    <option value="50" @selected($logPerPage === '50')>50 / trang</option>
                    <option value="100" @selected($logPerPage === '100')>100 / trang</option>
                    <option value="all" @selected($logPerPage === 'all')>Tất cả (max 500)</option>
                </select>
                <button type="submit" class="btn btn-secondary btn-sm">Lọc</button>
                @if ($hasActiveFilter)
                    <a href="{{ route('admin.dashboard', ['tab' => 'logs']) }}" class="btn btn-ghost btn-sm">Xóa lọc</a>
                @endif
            </form>
        @endif
    </div>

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
            <table>
                <thead>
                    <tr>
                        <th>Thời gian &amp; Nguồn</th>
                        <th>Hội thoại (Hỏi → Đáp)</th>
                        <th>Trạng thái</th>
                        <th class="th-num">Độ trễ / Tokens</th>
                        <th class="th-num"></th>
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
                        <tr class="is-row-clickable" onclick="openLogModal(@js($logPayload))">
                            <td style="white-space:nowrap">
                                <div class="cell-title num" style="font-size:13px">
                                    <span>{{ $log->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m H:i:s') }}</span>
                                    <span style="font-weight:500;color:var(--grey-500)">· {{ $sourceLabel }}</span>
                                </div>
                                <div class="cell-meta mono">
                                    {{ $log->cf_key_label ?? '—' }}@if ($providerTag !== '') · {{ $providerTag }}@endif
                                </div>
                            </td>
                            <td>
                                <div class="log-preview">
                                    @if ($promptPreview !== '')
                                        <div class="log-q">{{ $promptPreview }}</div>
                                    @endif
                                    @if ($replyPreview !== '')
                                        <div class="log-a">{{ $replyPreview }}</div>
                                    @elseif ($log->error_message)
                                        <div class="log-err-line">Lỗi: {{ $log->error_message }}</div>
                                    @else
                                        <div class="cell-meta">(Log cũ chưa lưu nội dung)</div>
                                    @endif
                                    @if ($satek !== null && (($satek['name'] ?? null) !== null || ($satek['phone'] ?? null) !== null || ($satek['summary'] ?? null) !== null))
                                        <div class="log-satek-pills">
                                            @if ($satek['name'] || $satek['phone'])
                                                <span class="pill pill-warn" style="font-size:11px;padding:1px 7px;">Lead: {{ collect([$satek['name'], $satek['phone']])->filter()->implode(' · ') }}</span>
                                            @endif
                                            @if ($satek['summary'])
                                                <span class="pill pill-neutral" style="display:inline-block;vertical-align:middle;font-size:11px;padding:1px 7px;max-width:340px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="{{ $satek['summary'] }}">Summary: {{ \Illuminate\Support\Str::limit($satek['summary'], 58) }}</span>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if ($log->status_code === 200)
                                    <span class="status-ok-quiet num"><span class="status-dot" aria-hidden="true"></span>200</span>
                                @else
                                    <span class="pill pill-err num">✕ {{ $log->status_code }}</span>
                                @endif
                            </td>
                            <td class="td-num">
                                <div style="font-weight:600;color:var(--grey-900)">{{ number_format($log->duration_ms) }} ms</div>
                                <div class="cell-meta">
                                    @if ($log->total_tokens)
                                        {{ number_format($log->total_tokens) }} tok
                                    @endif
                                    @if ($log->neurons !== null)
                                        {{ $log->total_tokens ? ' · ' : '' }}{{ number_format($log->neurons, 2) }} n
                                    @endif
                                </div>
                            </td>
                            <td class="td-num">
                                <button type="button" class="btn btn-ghost btn-sm" onclick="event.stopPropagation(); openLogModal(@js($logPayload))">Đọc</button>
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
