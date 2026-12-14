<section class="card" id="logs-section">
    <div class="card-head">
        <div>
            <h2>Nhật ký Request ({{ number_format($recentLogs->total()) }})</h2>
            <p class="card-sub">Theo dõi toàn bộ câu hỏi, câu trả lời AI, tokens và Neurons theo giờ Việt Nam (GMT+7).</p>
        </div>
        <form method="GET" action="{{ route('admin.dashboard') }}#logs-section" class="log-filter-bar">
            <input
                type="text"
                name="q"
                value="{{ $logSearch }}"
                class="input-well"
                placeholder="Tìm nội dung hỏi/đáp, key..."
                style="width:210px;padding:7px 10px;font-size:13px;"
            >
            <select name="status" class="input-well" style="width:auto;padding:7px 10px;font-size:13px;">
                <option value="all" @selected($logStatus === 'all')>Tất cả trạng thái</option>
                <option value="200" @selected($logStatus === '200')>200 OK</option>
                <option value="error" @selected($logStatus === 'error')>Lỗi (!= 200)</option>
            </select>
            <select name="per_page" class="input-well" style="width:auto;padding:7px 10px;font-size:13px;">
                <option value="25" @selected($logPerPage === '25')>25 dòng</option>
                <option value="50" @selected($logPerPage === '50')>50 dòng</option>
                <option value="100" @selected($logPerPage === '100')>100 dòng</option>
                <option value="all" @selected($logPerPage === 'all')>Tất cả (tối đa 500)</option>
            </select>
            <button type="submit" class="btn btn-secondary btn-sm">Lọc</button>
            @if ($logSearch !== '' || $logStatus !== 'all')
                <a href="{{ route('admin.dashboard') }}#logs-section" class="btn btn-ghost btn-sm">Xóa lọc</a>
            @endif
        </form>
    </div>

    @if ($recentLogs->isEmpty())
        <div class="empty">
            <h3>Không tìm thấy log nào</h3>
            <p>Thử mở trang <code class="inline-code">/demo</code> gửi một câu hỏi hoặc xóa bộ lọc tìm kiếm.</p>
        </div>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Thời gian (VN)</th>
                        <th>Nguồn &amp; Key</th>
                        <th>Nội dung (Hỏi → Đáp)</th>
                        <th>Trạng thái</th>
                        <th class="th-num">Tokens / Neurons</th>
                        <th class="th-num">Xử lý</th>
                        <th class="th-num">Chi tiết</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recentLogs as $log)
                        @php
                            $promptPreview = $log->latestUserPrompt();
                            $replyPreview = $log->response_text ?? '';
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
                                'reasoning_text' => $log->reasoning_text,
                                'error_message' => $log->error_message,
                            ];
                        @endphp
                        <tr>
                            <td class="cell-meta mono" style="white-space:nowrap" title="UTC: {{ $log->created_at?->toDateTimeString() }}">
                                {{ $log->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m H:i:s') }}
                            </td>
                            <td>
                                <div>
                                    @if ($log->widgetClient)
                                        <span class="pill pill-neutral">CDN</span> <strong>{{ $log->widgetClient->name }}</strong>
                                    @else
                                        <span class="pill pill-neutral">API</span> <strong>{{ $log->token_name ?? '—' }}</strong>
                                    @endif
                                </div>
                                <div class="cell-meta">
                                    Key: <code class="inline-code">{{ $log->cf_key_label ?? '—' }}</code>
                                    @if ($log->model && ! str_starts_with($log->model, '@cf/'))
                                        <span class="pill pill-groq" style="padding:1px 6px;font-size:10px">GROQ</span>
                                    @elseif ($log->cf_key_label)
                                        <span class="pill pill-cf" style="padding:1px 6px;font-size:10px">CF</span>
                                    @endif
                                </div>
                            </td>
                            <td>
                                <div class="log-preview">
                                    @if ($promptPreview !== '')
                                        <div class="log-line"><span class="log-role-tag">Hỏi:</span>{{ $promptPreview }}</div>
                                    @endif
                                    @if ($replyPreview !== '')
                                        <div class="log-line" style="color:var(--grey-700)"><span class="log-role-tag">Đáp:</span>{{ $replyPreview }}</div>
                                    @elseif ($log->error_message)
                                        <div class="log-line" style="color:var(--err-fg)"><span class="log-role-tag">Lỗi:</span>{{ $log->error_message }}</div>
                                    @else
                                        <div class="cell-meta">(Log cũ chưa lưu nội dung chi tiết)</div>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if ($log->status_code === 200)
                                    <span class="pill pill-ok">✓ 200</span>
                                @else
                                    <span class="pill pill-err">✕ {{ $log->status_code }}</span>
                                @endif
                            </td>
                            <td class="td-num">
                                @if ($log->total_tokens || $log->neurons !== null)
                                    <div>{{ $log->total_tokens ? number_format($log->total_tokens).' tok' : '—' }}</div>
                                    <div class="cell-meta">{{ $log->neurons !== null ? number_format($log->neurons, 2).' neurons' : '' }}</div>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="td-num">{{ number_format($log->duration_ms) }} ms</td>
                            <td class="td-num">
                                <button type="button" class="btn btn-secondary btn-sm" onclick="openLogModal(@js($logPayload))">Đọc</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($recentLogs->hasPages())
            <div class="pager">
                <span>Đang xem {{ $recentLogs->firstItem() }}–{{ $recentLogs->lastItem() }} / {{ number_format($recentLogs->total()) }} dòng</span>
                <div style="display:flex;gap:8px;">
                    @if ($recentLogs->onFirstPage())
                        <span class="btn btn-ghost btn-sm" style="opacity:0.4;pointer-events:none">← Trước</span>
                    @else
                        <a class="btn btn-secondary btn-sm" href="{{ $recentLogs->previousPageUrl() }}#logs-section">← Trước</a>
                    @endif
                    @if ($recentLogs->hasMorePages())
                        <a class="btn btn-secondary btn-sm" href="{{ $recentLogs->nextPageUrl() }}#logs-section">Sau →</a>
                    @else
                        <span class="btn btn-ghost btn-sm" style="opacity:0.4;pointer-events:none">Sau →</span>
                    @endif
                </div>
            </div>
        @endif
    @endif
</section>
