@php
    $ragProfiles = $simulatorProfiles ?? collect();
    $defaultRagProfile = $activeSimulatorProfile ?? $ragProfiles->first();
    $ragIndexVer = \App\Services\Satek\SatekCloudRagService::RAG_INDEX_CACHE_VERSION;
@endphp

<div class="rules-shell">
    {{-- Top Status Bar + 2 Focused Sub-Tabs (Refactoring UI: RUI-015, RUI-033, RUI-043) --}}
    <div class="rules-topbar">
        <div class="rules-topbar-meta">
            <span class="rules-mode-dot is-free"></span>
            <span>
                Động cơ: <strong>PHP RAG thuần (BM25-IDF + Precomputed TF · Cache {{ $ragIndexVer }})</strong>
                · 0đ · Không gọi Cloudflare / Luna
            </span>
        </div>

        <div class="seg-group rules-subtabs" role="tablist" aria-label="Chế độ kiểm thử RAG PHP">
            <button type="button" class="seg-btn" role="tab" data-rag-sub="xray" aria-pressed="true" aria-selected="true" onclick="switchRagSubTab('xray')">
                1. Thử truy vấn &amp; X-Ray
            </button>
            <button type="button" class="seg-btn" role="tab" data-rag-sub="bench" aria-pressed="false" aria-selected="false" onclick="switchRagSubTab('bench')">
                2. Stress Benchmark 50 chunks
            </button>
        </div>
    </div>

    {{-- ================= SUB-TAB 1: X-RAY TRUY VẤN ================= --}}
    <div class="rag-subpanel" data-rag-panel="xray">
        <section class="card rules-tester-card">
            <div class="card-head">
                <div>
                    <h2 class="card-title">Kiểm thử tìm kiếm PHP RAG trực tiếp (0đ · 0 API ngoài)</h2>
                    <p class="card-sub">Chọn kho kiến thức từ hồ sơ Simulator (hoặc dán KB tùy chỉnh), nhập câu hỏi để soi chính xác PHP chọn những đoạn nào, điểm BM25 và lý do chọn.</p>
                </div>
            </div>

            <div class="rules-tester-body">
                {{-- Source Selector Row --}}
                <div class="rag-controls-row">
                    <div class="f-group" style="flex:1;min-width:220px;">
                        <label for="rag-profile-select">Kho kiến thức (Hồ sơ Simulator)</label>
                        <select id="rag-profile-select" class="input-well" onchange="onRagProfileChange()">
                            @forelse ($ragProfiles as $p)
                                @php
                                    $pFiles = $p->normalizedKbFiles();
                                    $pEnabled = count(array_filter($pFiles, fn($f) => !empty($f['enabled'])));
                                    $pQna = count($p->normalizedQnaItems());
                                    $pKb = round(array_sum(array_column($pFiles, 'size')) / 1024, 1);
                                @endphp
                                <option value="{{ $p->id }}" @selected($defaultRagProfile && $defaultRagProfile->id === $p->id)>
                                    {{ $p->name }} ({{ $pEnabled }} file · {{ $pQna }} Q&amp;A · {{ $pKb }} KB)
                                </option>
                            @empty
                                <option value="">(Chưa có hồ sơ — dùng KB tùy chỉnh bên dưới)</option>
                            @endforelse
                        </select>
                    </div>

                    <div class="f-group" style="width:140px;">
                        <label for="rag-max-chunks">Số chunk lấy</label>
                        <select id="rag-max-chunks" class="input-well">
                            <option value="2">Top 2 chunks</option>
                            <option value="3" selected>Top 3 chunks</option>
                            <option value="4">Top 4 chunks</option>
                            <option value="5">Top 5 chunks</option>
                        </select>
                    </div>

                    <div class="f-group" style="width:130px;">
                        <label for="rag-max-qna">Số Q&amp;A lấy</label>
                        <select id="rag-max-qna" class="input-well">
                            <option value="1">Top 1 Q&amp;A</option>
                            <option value="2" selected>Top 2 Q&amp;A</option>
                            <option value="3">Top 3 Q&amp;A</option>
                        </select>
                    </div>
                </div>

                {{-- Optional Multi-turn Context Builder --}}
                <div class="rag-history-box">
                    <div class="rag-history-head">
                        <span class="f-hint" style="font-weight:600;color:var(--grey-800);">Ngữ cảnh hội thoại lượt trước (tùy chọn — dùng để test câu hỏi nối tiếp)</span>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                            <button type="button" class="btn btn-secondary btn-sm" onclick="ragAddHistoryRow('user', '')">+ Thêm lượt khách</button>
                            <button type="button" class="btn btn-secondary btn-sm" onclick="ragAddHistoryRow('assistant', '')">+ Thêm lượt bot</button>
                            <button type="button" class="btn btn-ghost btn-sm" onclick="ragClearHistory()">Xóa lịch sử</button>
                        </div>
                    </div>
                    <div id="rag-history-list" class="rag-history-list"></div>
                </div>

                {{-- Quick Preset Chips --}}
                <div class="rules-presets" role="group" aria-label="Mẫu câu hỏi test nhanh RAG PHP">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="fillRagPreset('Bảng giá các gói dịch vụ chính bên mình là bao nhiêu?', [])">Hỏi bảng giá</button>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="fillRagPreset('Còn gói cao hơn thì sao?', [{role:'user',content:'Cho mình xem gói cơ bản nhất'},{role:'assistant',content:'Bên em có gói khởi điểm phổ thông dành cho người mới ạ.'}])">Hỏi nối tiếp so sánh</button>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="fillRagPreset('Alo shop ơi hôm qua mình họp với team cả sáng để chốt kế hoạch triển khai quý này, trước giờ hay bị chậm tiến độ nên sếp khá kỹ tính. Cho mình hỏi nhanh chính sách bảo hành và hỗ trợ kỹ thuật bên mình thế nào?', [])">Tin kể lể dài (300+ ký tự)</button>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="fillRagPreset('chinh sach bao hanh hoan tien va thanh toan the nao', [])">Tiếng Việt không dấu</button>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="fillRagPreset('ko bik ben shop co uu dai gi ko v cho xin link xem chi tiet', [])">Teencode + Xin link</button>
                </div>

                {{-- Query Input Row --}}
                <div class="rules-tester-row">
                    <input type="text" id="rag-question-input" class="input-well" placeholder="Nhập câu hỏi khách hàng cần tìm trong kho kiến thức..." autocomplete="off">
                    <button type="button" id="rag-test-btn" class="btn btn-primary" onclick="runRagLabTest()">Chạy RAG PHP</button>
                </div>

                {{-- Optional Ad-hoc Custom KB --}}
                <details class="f-advanced" style="margin-top:4px;">
                    <summary>
                        <span>Hoặc dán kho kiến thức tùy chỉnh (ghi đè hồ sơ khi ô này có chữ)</span>
                        <span class="f-hint">Hỗ trợ cả văn bản thường lẫn thẻ &lt;file name="..."&gt;</span>
                    </summary>
                    <div style="margin-top:10px;">
                        <textarea id="rag-custom-kb" class="input-well mono" style="min-height:110px;font-size:12.5px;" placeholder="Để trống để dùng hồ sơ Simulator đã chọn ở trên. Nếu muốn test nhanh 1 kho riêng, dán nội dung vào đây..."></textarea>
                    </div>
                </details>

                <div id="rag-test-error" class="alert alert-err" style="margin:0" hidden></div>
            </div>
        </section>

        {{-- X-Ray Output Area --}}
        <div id="rag-xray-result" class="rag-xray-stack" hidden>
            {{-- 4 Crisp KPI Cards --}}
            <div class="rules-kpi-grid">
                <div class="card rules-kpi">
                    <span class="rules-kpi-label">Tốc độ PHP thuần</span>
                    <div class="rules-kpi-val num" id="rag-kpi-ms">0 ms</div>
                    <p class="rules-kpi-desc" id="rag-kpi-ms-sub">Index + BM25</p>
                </div>
                <div class="card rules-kpi">
                    <span class="rules-kpi-label">Nén kho kiến thức</span>
                    <div class="rules-kpi-val num" id="rag-kpi-saved">0%</div>
                    <p class="rules-kpi-desc num" id="rag-kpi-tokens">0 → 0 tok</p>
                </div>
                <div class="card rules-kpi">
                    <span class="rules-kpi-label">Đoạn trích xuất</span>
                    <div class="rules-kpi-val num" id="rag-kpi-chunks">0 / 0</div>
                    <p class="rules-kpi-desc" id="rag-kpi-files">0 file · 0 Q&amp;A</p>
                </div>
                <div class="card rules-kpi">
                    <span class="rules-kpi-label">Độ lệch từ vựng (OOV)</span>
                    <div class="rules-kpi-val num" id="rag-kpi-oov">0%</div>
                    <p class="rules-kpi-desc" id="rag-kpi-mode">sparse</p>
                </div>
            </div>

            {{-- Query X-Ray Card --}}
            <section class="card">
                <div class="card-head">
                    <div>
                        <h2 class="card-title">Giải phẫu truy vấn PHP (Query X-Ray)</h2>
                        <p class="card-sub">Hiển thị cách PHP tách câu trọng tâm, ghép ngữ cảnh hội thoại và chọn từ khóa neo trước khi chấm điểm BM25.</p>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="ragPinLastTurnToHistory()">+ Đưa câu này vào lịch sử để hỏi tiếp</button>
                </div>
                <div class="rag-xray-grid" id="rag-xray-details"></div>
            </section>

            {{-- Picked Chunks --}}
            <section class="card">
                <div class="card-head">
                    <div>
                        <h2 class="card-title">Các đoạn kiến thức ĐƯỢC CHỌN gửi vào AI</h2>
                        <p class="card-sub">Sắp xếp đúng thứ tự ưu tiên mà PHP RAG chèn vào System Prompt.</p>
                    </div>
                    <span class="pill pill-ok num" id="rag-picked-count-pill">0 chunks</span>
                </div>
                <div id="rag-picked-list" class="rag-chunk-list"></div>
            </section>

            {{-- Picked Q&A (hidden when empty) --}}
            <section class="card" id="rag-qna-card" hidden>
                <div class="card-head">
                    <div>
                        <h2 class="card-title">Mục Q&amp;A được chọn</h2>
                        <p class="card-sub">Các cặp Hỏi – Đáp khớp cao nhất từ &lt;qna_list&gt;.</p>
                    </div>
                </div>
                <div id="rag-qna-list" class="rag-chunk-list"></div>
            </section>

            {{-- Runner-Up Candidates --}}
            <section class="card" id="rag-runnerup-card" hidden>
                <details class="rag-runnerup-details">
                    <summary>
                        <span>Top ứng viên xếp sau (bị loại khỏi Top K)</span>
                        <span class="f-hint" id="rag-runnerup-hint">Bấm để đối chiếu điểm BM25</span>
                    </summary>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th style="width:28%;">Tệp / Tiêu đề</th>
                                    <th>Trích đoạn nội dung</th>
                                    <th style="width:110px;text-align:right;">Điểm BM25</th>
                                </tr>
                            </thead>
                            <tbody id="rag-runnerup-tbody"></tbody>
                        </table>
                    </div>
                </details>
            </section>
        </div>
    </div>

    {{-- ================= SUB-TAB 2: STRESS BENCHMARK 50 CHUNKS ================= --}}
    <div class="rag-subpanel" data-rag-panel="bench" hidden>
        <section class="card">
            <div class="card-head">
                <div>
                    <h2 class="card-title">Stress Benchmark 50 chunks thực chiến (0đ · chạy trực tiếp trên server)</h2>
                    <p class="card-sub">
                        Kiểm thử công tâm với kho giả lập <strong>50 file tên mã hóa UUID</strong> (xác suất trúng ngẫu nhiên Top-3 chỉ <strong>6%</strong>),
                        gồm 36 case gai góc chia 7 nhóm — từ tin kể lể 350+ ký tự, hội thoại sâu 5 lượt đến biên giới paraphrase ẩn dụ &amp; xuyên ngôn ngữ.
                    </p>
                </div>
                <button type="button" id="rag-bench-btn" class="btn btn-primary" onclick="runRagLabBenchmark()">Chạy Stress Test ngay (0đ)</button>
            </div>

            <div id="rag-bench-error" class="alert alert-err" style="margin:16px 20px;" hidden></div>

            <div id="rag-bench-empty" class="empty" style="padding:36px 24px;">
                <div class="empty-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                </div>
                <h3>Sẵn sàng đo hiệu năng PHP RAG trên server thật</h3>
                <p>Bấm nút <strong>Chạy Stress Test ngay (0đ)</strong> ở góc trên bên phải để đo trực tiếp Recall@Top3 và độ trễ p50/p95 (chạy khoảng ~0,2 giây, không tốn token AI).</p>
            </div>

            <div id="rag-bench-result" hidden>
                <div class="rules-kpi-grid" style="padding:18px 20px 0;">
                    <div class="card rules-kpi" style="box-shadow:none;background:var(--well);">
                        <span class="rules-kpi-label">Tỷ lệ trúng (Recall@Top3)</span>
                        <div class="rules-kpi-val num" id="rag-b-rate">0%</div>
                        <p class="rules-kpi-desc num" id="rag-b-counts">0 / 0 case</p>
                    </div>
                    <div class="card rules-kpi" style="box-shadow:none;background:var(--well);">
                        <span class="rules-kpi-label">Độ trễ trung vị (p50)</span>
                        <div class="rules-kpi-val num" id="rag-b-p50">0 ms</div>
                        <p class="rules-kpi-desc">50 chunks · Precomputed TF</p>
                    </div>
                    <div class="card rules-kpi" style="box-shadow:none;background:var(--well);">
                        <span class="rules-kpi-label">Độ trễ cao nhất (p95)</span>
                        <div class="rules-kpi-val num" id="rag-b-p95">0 ms</div>
                        <p class="rules-kpi-desc num" id="rag-b-total">Tổng 0 ms</p>
                    </div>
                    <div class="card rules-kpi" style="box-shadow:none;background:var(--well);">
                        <span class="rules-kpi-label">Quy mô đề thi</span>
                        <div class="rules-kpi-val num" id="rag-b-kb">50 chunks</div>
                        <p class="rules-kpi-desc num" id="rag-b-base">Ngẫu nhiên: 6%</p>
                    </div>
                </div>

                <div class="table-wrap" style="margin-top:16px;">
                    <table>
                        <thead>
                            <tr>
                                <th>Nhóm kiểm thử</th>
                                <th style="width:120px;text-align:right;">Đạt / Tổng</th>
                                <th style="width:220px;">Tỷ lệ trúng</th>
                            </tr>
                        </thead>
                        <tbody id="rag-b-cat-tbody"></tbody>
                    </table>
                </div>

                <div id="rag-b-fail-wrap" style="padding:16px 20px 20px;border-top:1px solid var(--grey-200);" hidden>
                    <h3 style="margin:0 0 4px;font-size:14px;font-weight:700;color:var(--grey-900);">Các case PHP thuần bị trượt (vùng cần Hybrid bge-m3 + Reranker)</h3>
                    <p class="card-sub" style="margin-bottom:12px;">Minh bạch rõ biên giới của tìm kiếm từ khóa PHP thuần để tránh ảo tưởng khi tắt lớp ngữ nghĩa AI.</p>
                    <div class="table-wrap" style="border:1px solid var(--grey-200);border-radius:var(--radius-md);">
                        <table>
                            <thead>
                                <tr>
                                    <th style="width:22%;">Nhóm</th>
                                    <th>Câu hỏi test</th>
                                    <th style="width:130px;">Kỳ vọng chứa</th>
                                    <th style="width:200px;">File PHP đã chọn</th>
                                </tr>
                            </thead>
                            <tbody id="rag-b-fail-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
