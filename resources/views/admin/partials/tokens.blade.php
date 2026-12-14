<section class="card card-narrow">
    <div class="card-head">
        <div>
            <h2>Server API Tokens</h2>
            <p class="card-sub">Dùng Bearer Token chuẩn OpenAI để gọi Cloudflare/Groq pool từ Satek CRM hoặc backend khác.</p>
        </div>
    </div>

    <div class="card-body">
        <div style="background:var(--well);border-radius:10px;padding:12px 14px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-bottom:20px;">
            <div style="font-size:13px;color:var(--grey-700);line-height:1.6;">
                <div><strong>Base URL:</strong> <code class="inline-code">{{ $baseUrl }}/api/v1</code></div>
                <div><strong>Model mặc định:</strong> <code class="inline-code">default</code> hoặc <code class="inline-code">{{ $defaultModel }}</code></div>
            </div>
            <button type="button" class="btn btn-secondary btn-sm" onclick="copyText(@js($baseUrl.'/api/v1'), this)">Copy URL</button>
        </div>

        <form method="POST" action="{{ route('admin.tokens.store') }}" class="inline-form">
            @csrf
            <input type="text" name="token_name" class="input-well" placeholder="Tên ứng dụng (vd: satek-crm, n8n)" required>
            <button type="submit" class="btn btn-secondary btn-md" style="white-space:nowrap">+ Tạo Token</button>
        </form>

        @if ($apiTokens->isEmpty())
            <div class="empty" style="padding:28px 16px">
                <h3>Chưa có API token nào</h3>
                <p>Nhập tên ứng dụng phía trên để cấp Bearer Token mới.</p>
            </div>
        @else
            <div class="table-wrap" style="margin:0 -24px">
                <table>
                    <thead>
                        <tr>
                            <th>Tên Token</th>
                            <th>Dùng gần nhất</th>
                            <th class="th-num"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($apiTokens as $token)
                            <tr>
                                <td><strong>{{ $token->name }}</strong></td>
                                <td class="cell-meta">{{ $token->last_used_at?->diffForHumans() ?? 'Chưa dùng' }}</td>
                                <td class="td-num">
                                    <form method="POST" action="{{ route('admin.tokens.delete', $token->id) }}" style="margin:0">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger-ghost btn-sm" onclick="return confirm('Thu hồi token {{ $token->name }}?')">Thu hồi</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>
