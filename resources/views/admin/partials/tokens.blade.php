<section class="card">
    <div class="card-head">
        <div>
            <h2>Server API Tokens (Chuẩn OpenAI cho Satek CRM)</h2>
            <p class="card-sub">Tạo token dán vào cấu hình API key phía backend để gọi Cloudflare/Groq pool.</p>
        </div>
    </div>
    <div class="card-body">
        <div style="background:var(--well);border-radius:10px;padding:12px 14px;font-size:12.5px;line-height:1.65;margin-bottom:14px;color:var(--grey-700);">
            <div><strong>OpenAI-compatible Base URL:</strong> <code class="inline-code">{{ $baseUrl }}/api/v1</code></div>
            <div><strong>Model mặc định:</strong> <code class="inline-code">default</code> hoặc <code class="inline-code">{{ $defaultModel }}</code></div>
        </div>
        <form method="POST" action="{{ route('admin.tokens.store') }}" class="inline-form">
            @csrf
            <input type="text" name="token_name" class="input-well" placeholder="Tên ứng dụng (vd: satek-crm, n8n)" required>
            <button type="submit" class="btn btn-secondary btn-md" style="white-space:nowrap">+ Tạo Token</button>
        </form>

        @if ($apiTokens->isEmpty())
            <p class="card-sub" style="padding:12px 0 4px">Chưa có API token nào được tạo.</p>
        @else
            <div class="table-wrap">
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
