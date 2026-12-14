<section class="card">
    <div class="card-head">
        <div>
            <h2>Key nhúng CDN cho Website</h2>
            <p class="card-sub">Mỗi website có mã <code class="inline-code">data-code</code> riêng, whitelist domain, prompt và giới hạn ngày độc lập.</p>
        </div>
    </div>

    @if ($widgets->isEmpty())
        <div class="empty">
            <div class="empty-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            </div>
            <h3>Chưa có Key CDN nào</h3>
            <p>Tạo key đầu tiên để lấy đoạn thẻ script nhúng khung chat AI vào website của bạn.</p>
            <button type="button" class="btn btn-primary btn-sm" onclick="openCreateModal()">+ Tạo Key CDN đầu tiên</button>
        </div>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Website &amp; Cấu hình</th>
                        <th>Mã nhúng CDN</th>
                        <th>Trạng thái</th>
                        <th class="th-num">Hôm nay / Tổng</th>
                        <th class="th-num">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($widgets as $w)
                        @php
                            $compactSnippet = '<script src="'.$baseUrl.'/cdn/widget.iife.js" data-code="'.$w->site_code.'" async></script>';
                            $snippet = $compactSnippet;
                            $widgetPayload = [
                                'id' => $w->id,
                                'name' => $w->name,
                                'allowed_domains' => $w->allowed_domains,
                                'allow_localhost' => $w->allow_localhost,
                                'bot_name' => $w->bot_name,
                                'welcome_message' => $w->welcome_message,
                                'primary_color' => $w->primary_color,
                                'position' => $w->position,
                                'system_prompt' => $w->system_prompt,
                                'reasoning_effort' => $w->reasoning_effort,
                                'daily_limit' => $w->daily_limit,
                                'is_active' => $w->is_active,
                            ];
                        @endphp
                        <tr>
                            <td>
                                <div class="cell-title">
                                    <span style="width:10px;height:10px;border-radius:50%;background:{{ $w->primary_color }};display:inline-block;flex-shrink:0" aria-hidden="true"></span>
                                    <span>{{ $w->name }}</span>
                                </div>
                                <div class="cell-meta">
                                    Bot: <strong>{{ $w->bot_name }}</strong> · Effort: {{ $w->reasoning_effort }}
                                    <br>
                                    Domain: {{ $w->allowed_domains ?: ($w->allow_localhost ? 'chỉ localhost' : 'chưa đặt') }}
                                </div>
                            </td>
                            <td>
                                <div class="snippet-bar">
                                    <span class="snippet-text mono" title="{{ $snippet }}">{{ $compactSnippet }}</span>
                                    <button type="button" class="btn btn-secondary btn-sm" onclick="copyText(@js($snippet), this)">Copy JS</button>
                                </div>
                                <div class="cell-meta">
                                    Code: <code class="inline-code">{{ $w->site_code }}</code>
                                    · <a href="{{ route('demo', ['code' => $w->site_code]) }}" target="_blank" style="color:var(--primary-600);font-weight:600;text-decoration:none">Test /demo ↗</a>
                                </div>
                            </td>
                            <td>
                                @if ($w->is_active)
                                    <span class="pill pill-ok">✓ Hoạt động</span>
                                @else
                                    <span class="pill pill-err">✕ Tạm tắt</span>
                                @endif
                            </td>
                            <td class="td-num">
                                <div style="font-weight:600;color:var(--grey-900)">
                                    {{ number_format($w->today_requests) }}
                                    <span style="font-weight:400;color:var(--grey-500)">/ {{ $w->daily_limit > 0 ? number_format($w->daily_limit) : '∞' }}</span>
                                </div>
                                <div class="cell-meta">Tổng: {{ number_format($w->request_count) }}</div>
                            </td>
                            <td class="td-num">
                                <div class="row-actions">
                                    <button type="button" class="btn btn-secondary btn-sm" onclick="openEditModal(@js($widgetPayload))">Sửa</button>
                                    <form method="POST" action="{{ route('admin.widgets.toggle', $w) }}" style="margin:0">
                                        @csrf
                                        <button type="submit" class="btn btn-ghost btn-sm">{{ $w->is_active ? 'Tắt' : 'Bật' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.widgets.rotate', $w) }}" style="margin:0">
                                        @csrf
                                        <button type="submit" class="btn btn-ghost btn-sm" onclick="return confirm('Đổi mã nhúng mới cho {{ $w->name }}? Mã cũ sẽ ngưng hoạt động.')">Xoay mã</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.widgets.delete', $w) }}" style="margin:0">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger-ghost btn-sm" onclick="return confirm('Xóa key CDN {{ $w->name }}?')">Xóa</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
