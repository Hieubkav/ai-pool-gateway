@php
    $ragProfiles = $simulatorProfiles ?? collect();
    $defaultRagProfile = $activeSimulatorProfile ?? $ragProfiles->first();
@endphp

<div class="rules-shell">
    {{-- Clean Top Bar: 2 minimal modes --}}
    <div class="rules-topbar">
        <div class="rules-topbar-meta">
            <span class="rules-mode-dot is-free"></span>
            <span>Kiểm tra <strong>PHP RAG (0đ)</strong> — xem bot lấy đúng đoạn kiến thức nào khi khách hỏi</span>
        </div>

        <div class="seg-group rules-subtabs" role="tablist" aria-label="Chế độ kiểm thử RAG">
            <button type="button" class="seg-btn" role="tab" data-rag-sub="xray" aria-pressed="true" aria-selected="true" onclick="switchRagSubTab('xray')">
                Thử tìm kiếm
            </button>
            <button type="button" class="seg-btn" role="tab" data-rag-sub="bench" aria-pressed="false" aria-selected="false" onclick="switchRagSubTab('bench')">
                Đo tốc độ 50 file
            </button>
        </div>
    </div>

    {{-- ================= CHẾ ĐỘ 1: GỌN 3 BƯỚC (KHO -> HỎI -> KẾT QUẢ) ================= --}}
    <div class="rag-subpanel" data-rag-panel="xray">
        <section class="card rag-simple-card">
            <div class="rag-simple-form">
                {{-- Bước 1: Chọn kho kiến thức --}}
                <div class="rag-step-block">
                    <div class="rag-step-head">
                        <label for="rag-profile-select" class="rag-step-label">1. Kho kiến thức</label>
                        <button type="button" class="btn btn-ghost btn-sm" id="rag-toggle-custom-btn" onclick="ragToggleCustomKb()">Dán nội dung tự nhập</button>
                    </div>

                    <select id="rag-profile-select" class="input-well" onchange="onRagProfileChange()">
                        @forelse ($ragProfiles as $p)
                            @php
                                $pFiles = $p->normalizedKbFiles();
                                $pEnabled = count(array_filter($pFiles, fn($f) => !empty($f['enabled'])));
                                $pQna = count($p->normalizedQnaItems());
                            @endphp
                            <option value="{{ $p->id }}" @selected($defaultRagProfile && $defaultRagProfile->id === $p->id)>
                                {{ $p->name }} — {{ $pEnabled }} tệp kiến thức · {{ $pQna }} Q&amp;A
                            </option>
                        @empty
                            <option value="">(Chưa có hồ sơ — bấm "Dán nội dung tự nhập")</option>
                        @endforelse
                    </select>

                    <div id="rag-custom-kb-wrap" hidden>
                        <textarea id="rag-custom-kb" class="input-well" style="min-height:110px;font-size:13px;" placeholder="Dán tài liệu / bảng giá muốn test vào đây (để trống nếu muốn dùng hồ sơ ở trên)..."></textarea>
                    </div>
                </div>

                {{-- Bước 2: Đặt câu hỏi --}}
                <div class="rag-step-block">
                    <div class="rag-step-head">
                        <label for="rag-question-input" class="rag-step-label">2. Câu hỏi khách hàng</label>
                        <span class="f-hint">Nhấn Enter để tìm ngay</span>
                    </div>

                    <div class="rules-tester-row">
                        <input type="text" id="rag-question-input" class="input-well" placeholder="VD: Gói website giá bao nhiêu? Hoặc chính sách bảo hành thế nào?" autocomplete="off">
                        <button type="button" id="rag-test-btn" class="btn btn-primary" onclick="runRagLabTest()">Tìm trong kho</button>
                    </div>

                    <div class="rules-presets" role="group" aria-label="Câu hỏi gợi ý">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="fillRagPreset('Bảng giá các gói dịch vụ chính là bao nhiêu?', [])">Hỏi bảng giá</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="fillRagPreset('chinh sach bao hanh va hoan tien the nao', [])">Không dấu</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="fillRagPreset('ko bik ben shop co uu dai gi ko v', [])">Teencode</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="fillRagPreset('Còn gói cao hơn thì sao?', [{role:'user',content:'Cho mình xem gói cơ bản nhất'},{role:'assistant',content:'Bên em có gói khởi điểm phổ thông dành cho người mới ạ.'}])">Hỏi nối tiếp</button>
                    </div>
                </div>

                {{-- Lịch sử nối tiếp: chỉ hiện khi có lượt trước hoặc bấm mở --}}
                <div id="rag-history-wrap" class="rag-history-mini" hidden>
                    <div class="rag-history-head">
                        <span class="f-hint" style="font-weight:600;color:var(--grey-800);">Lượt chat trước (đang gắn ngữ cảnh)</span>
                        <button type="button" class="btn btn-ghost btn-sm" onclick="ragClearHistory()">Bỏ ngữ cảnh</button>
                    </div>
                    <div id="rag-history-list" class="rag-history-list"></div>
                </div>

                <div id="rag-test-error" class="alert alert-err" style="margin:0" hidden></div>
            </div>
        </section>

        {{-- Bước 3: Kết quả tìm ra --}}
        <section id="rag-xray-result" class="card" style="margin-top:16px;" hidden>
            <div class="rag-result-summary">
                <div>
                    <div class="rag-result-headline" id="rag-summary-headline">Tìm thấy 0 đoạn kiến thức</div>
                    <div class="rag-result-sub num" id="rag-summary-sub">0 ms · Nén kho 0 → 0 token</div>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" onclick="ragPinLastTurnToHistory()">Hỏi nối tiếp câu này →</button>
            </div>

            {{-- Danh sách đoạn kiến thức bot sẽ đọc --}}
            <div id="rag-picked-list" class="rag-chunk-list"></div>

            {{-- Mục Q&A khớp (chỉ hiện nếu có) --}}
            <div id="rag-qna-card" class="rag-qna-section" hidden>
                <div class="rag-section-divider">Câu Q&amp;A khớp từ kho Hỏi – Đáp</div>
                <div id="rag-qna-list" class="rag-chunk-list"></div>
            </div>

            {{-- Chi tiết kỹ thuật (gấp gọn mặc định) --}}
            <details class="rag-dev-details">
                <summary>
                    <span>Xem chi tiết kỹ thuật (từ khóa neo, điểm BM25 &amp; đoạn bị loại)</span>
                    <span class="f-hint">Bấm để mở</span>
                </summary>
                <div class="rag-dev-body">
                    <div class="rag-xray-grid" id="rag-xray-details" style="padding:0 0 14px;"></div>
                    <div id="rag-runnerup-card" hidden>
                        <div class="rag-xray-label" style="margin-bottom:8px;">Các đoạn xếp sau (không gửi vào AI)</div>
                        <div class="table-wrap" style="border:1px solid var(--grey-200);border-radius:var(--radius-md);">
                            <table>
                                <thead>
                                    <tr>
                                        <th style="width:30%;">Tệp / Mục</th>
                                        <th>Nội dung tóm tắt</th>
                                        <th style="width:100px;text-align:right;">BM25</th>
                                    </tr>
                                </thead>
                                <tbody id="rag-runnerup-tbody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </details>
        </section>
    </div>

    {{-- ================= CHẾ ĐỘ 2: ĐO TỐC ĐỘ & ĐỘ CHÍNH XÁC 50 FILE ================= --}}
    <div class="rag-subpanel" data-rag-panel="bench" hidden>
        <section class="card">
            <div class="card-head">
                <div>
                    <h2 class="card-title">Đo độ chính xác &amp; tốc độ trên kho 50 file (0đ)</h2>
                    <p class="card-sub">Chạy 36 câu hỏi mẫu (từ khóa, kể lể dài, hội thoại sâu, không dấu, teencode...) trực tiếp trên server thật (~0,2 giây).</p>
                </div>
                <button type="button" id="rag-bench-btn" class="btn btn-primary" onclick="runRagLabBenchmark()">Chạy đo ngay</button>
            </div>

            <div id="rag-bench-error" class="alert alert-err" style="margin:16px 20px;" hidden></div>

            <div id="rag-bench-empty" class="empty" style="padding:36px 24px;">
                <h3>Bấm "Chạy đo ngay" để kiểm tra sức khỏe PHP RAG</h3>
                <p>Không gọi AI ngoài, không tốn phí — trả kết quả tỷ lệ tìm trúng và tốc độ xử lý ngay trên máy chủ này.</p>
            </div>

            <div id="rag-bench-result" hidden>
                <div class="rag-bench-summary">
                    <div class="rag-bench-stat">
                        <span class="rules-kpi-label">Tỷ lệ tìm trúng</span>
                        <strong class="num" id="rag-b-rate">0%</strong>
                        <span class="f-hint num" id="rag-b-counts">0 / 0 câu</span>
                    </div>
                    <div class="rag-bench-stat">
                        <span class="rules-kpi-label">Tốc độ trung bình (p50)</span>
                        <strong class="num" id="rag-b-p50">0 ms</strong>
                        <span class="f-hint num" id="rag-b-p95">p95: 0 ms</span>
                    </div>
                    <div class="rag-bench-stat">
                        <span class="rules-kpi-label">Quy mô kho test</span>
                        <strong class="num" id="rag-b-kb">50 file</strong>
                        <span class="f-hint num" id="rag-b-base">Tổng 0 ms</span>
                    </div>
                </div>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Nhóm câu hỏi</th>
                                <th style="width:110px;text-align:right;">Đạt</th>
                                <th style="width:200px;">Tỷ lệ</th>
                            </tr>
                        </thead>
                        <tbody id="rag-b-cat-tbody"></tbody>
                    </table>
                </div>

                <details id="rag-b-fail-wrap" class="rag-dev-details" hidden>
                    <summary>
                        <span>Xem các câu PHP thuần không tìm trúng (cần lớp AI ngữ nghĩa)</span>
                        <span class="f-hint">Bấm để mở</span>
                    </summary>
                    <div class="rag-dev-body">
                        <div class="table-wrap" style="border:1px solid var(--grey-200);border-radius:var(--radius-md);">
                            <table>
                                <thead>
                                    <tr>
                                        <th style="width:24%;">Nhóm</th>
                                        <th>Câu hỏi</th>
                                        <th style="width:130px;">Cần thấy</th>
                                        <th style="width:190px;">PHP đã chọn</th>
                                    </tr>
                                </thead>
                                <tbody id="rag-b-fail-tbody"></tbody>
                            </table>
                        </div>
                    </div>
                </details>
            </div>
        </section>
    </div>
</div>
