        var modal = document.getElementById('widget-modal');
        var logModal = document.getElementById('log-detail-modal');
        var form = document.getElementById('widget-form');

        function toggleAdminSidebar() {
            var collapsed = document.body.classList.toggle('sidebar-collapsed');
            var btn = document.getElementById('sidebar-collapse-btn');
            if (btn) btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            try {
                localStorage.setItem('satek_admin_sidebar_collapsed', collapsed ? '1' : '0');
            } catch (e) {}
        }

        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && String(e.key || '').toLowerCase() === 'b') {
                var tag = (document.activeElement && document.activeElement.tagName || '').toLowerCase();
                if (tag === 'input' || tag === 'textarea' || tag === 'select') return;
                e.preventDefault();
                toggleAdminSidebar();
            }
        });

        var TAB_META = {
            pool: {
                title: 'Nguồn AI & Key',
                desc: 'Quản lý khóa Cloudflare, Groq, Luna và theo dõi hạn mức sử dụng.'
            },
            logs: {
                title: 'Lịch sử hội thoại',
                desc: 'Xem lại hỏi đáp khách hàng, ngữ cảnh AI và chi phí (giờ VN).'
            },
            widgets: {
                title: 'Khung chat Web',
                desc: 'Cấp mã nhúng khung chat cho từng website và đặt giới hạn theo ngày.'
            },
            tokens: {
                title: 'Mã kết nối API',
                desc: 'Tạo mã xác thực để kết nối CRM hoặc hệ thống nội bộ vào Gateway.'
            },
            simulator: {
                title: 'Thử nghiệm Bot',
                desc: 'Chạy thử cấu hình chatbot với kho kiến thức thật trước khi đưa lên web.'
            },
            rules: {
                title: 'An ninh & Quy tắc',
                desc: 'Xem và kiểm thử các lớp chống spam, lọc bảo mật và quy trình xử lý F0–F8.'
            },
            constants: {
                title: 'Hằng số & Bộ lọc',
                desc: 'Toàn bộ hằng số SĐT, họ tên, trí nhớ 7 ô, từ điển đồng nghĩa, hậu kiểm F7 và cấm lưu Cache.'
            },
            rag: {
                title: 'Tra cứu kiến thức',
                desc: 'Nhập thử câu hỏi để xem bộ lọc tìm đúng đoạn tài liệu nào trong kho.'
            },
            settings: {
                title: 'Cài đặt',
                desc: 'Quản lý ngân sách và đơn giá OpenAI Luna.'
            }
        };

        function syncLunaBudgetPreview() {
            var usdEl = document.getElementById('set-luna-budget-usd');
            var rateEl = document.getElementById('set-luna-usd-vnd');
            var hintEl = document.getElementById('set-luna-budget-vnd-hint');
            if (!usdEl || !rateEl || !hintEl) return;
            var usd = Math.max(0, Number(usdEl.value || 0));
            var rate = Math.max(0, Number(rateEl.value || 0));
            var vnd = Math.round(usd * rate);
            hintEl.textContent = '≈ ' + vnd.toLocaleString('vi-VN') + 'đ';
        }

        function switchTab(tab, updateUrl) {
            if (!TAB_META[tab]) tab = 'pool';
            document.querySelectorAll('[data-tab-btn]').forEach(function (btn) {
                btn.setAttribute('aria-selected', btn.getAttribute('data-tab-btn') === tab ? 'true' : 'false');
            });
            document.querySelectorAll('[data-tab-panel]').forEach(function (panel) {
                if (panel.getAttribute('data-tab-panel') === tab) {
                    panel.removeAttribute('hidden');
                } else {
                    panel.setAttribute('hidden', '');
                }
            });
            document.getElementById('page-title').textContent = TAB_META[tab].title;
            document.getElementById('page-desc').textContent = TAB_META[tab].desc;

            var kpiStrip = document.getElementById('global-kpi-strip');
            var primaryCta = document.getElementById('page-primary-cta');
            if (kpiStrip) {
                if (tab === 'simulator' || tab === 'rules' || tab === 'constants' || tab === 'rag' || tab === 'settings') kpiStrip.setAttribute('hidden', '');
                else kpiStrip.removeAttribute('hidden');
            }
            if (primaryCta) {
                if (tab === 'simulator' || tab === 'rules' || tab === 'constants' || tab === 'rag' || tab === 'settings') primaryCta.setAttribute('hidden', '');
                else primaryCta.removeAttribute('hidden');
            }

            if (updateUrl !== false && window.history && window.history.replaceState) {
                var url = new URL(window.location.href);
                url.searchParams.set('tab', tab);
                if (tab !== 'logs') {
                    ['range', 'date_from', 'date_to', 'q', 'status', 'per_page', 'page'].forEach(function (k) {
                        url.searchParams.delete(k);
                    });
                }
                window.history.replaceState({}, '', url.toString());
            }
        }

        document.querySelectorAll('[data-tab-btn]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                switchTab(btn.getAttribute('data-tab-btn'), true);
            });
        });
        switchTab(@json($currentTab), false);

        function filterPoolProvider(provider) {
            document.querySelectorAll('[data-pool-filter]').forEach(function (btn) {
                btn.setAttribute('aria-pressed', btn.getAttribute('data-pool-filter') === provider ? 'true' : 'false');
            });
            document.querySelectorAll('[data-pool-row]').forEach(function (row) {
                var match = provider === 'all' || row.getAttribute('data-pool-row') === provider;
                row.style.display = match ? '' : 'none';
            });
        }

        function copyText(text, btn) {
            navigator.clipboard.writeText(String(text).trim()).then(function () {
                var prev = btn.textContent;
                btn.textContent = 'Đã copy ✓';
                setTimeout(function () { btn.textContent = prev; }, 1400);
            });
        }

        function setBrandPreset(color) {
            document.getElementById('f-color').value = color;
            syncPreview();
        }

        function syncPreview() {
            var color = document.getElementById('f-color').value || '#2563eb';
            document.getElementById('pv-hdr').textContent = document.getElementById('f-bot-name').value || 'Trợ lý AI';
            document.getElementById('pv-hdr').style.background = color;
            document.getElementById('pv-welcome').textContent = document.getElementById('f-welcome').value || 'Xin chào!';
        }

        function openCreateModal() {
            document.getElementById('modal-title').textContent = 'Tạo Key CDN mới';
            document.getElementById('modal-desc').textContent = 'Cấp mã nhúng dán thẳng vào website, sử dụng pool Cloudflare + Groq của server này.';
            document.getElementById('modal-submit').textContent = 'Tạo Key CDN';
            form.action = @json(route('admin.widgets.store'));
            document.getElementById('form-method').value = 'POST';
            document.getElementById('active-row').style.display = 'none';
            document.getElementById('f-advanced').open = false;

            document.getElementById('f-name').value = '';
            document.getElementById('f-domains').value = '';
            document.getElementById('f-prompt').value = '';
            document.getElementById('f-effort').value = 'low';
            document.getElementById('f-limit').value = '500';
            document.getElementById('f-localhost').checked = true;
            document.getElementById('f-active').checked = true;
            document.getElementById('f-bot-name').value = 'Trợ lý AI';
            document.getElementById('f-color').value = '#2563eb';
            document.getElementById('f-welcome').value = 'Xin chào! Tôi có thể giúp gì cho bạn hôm nay?';
            document.getElementById('f-position').value = 'bottom-right';

            syncPreview();
            modal.showModal();
        }

        function openEditModal(w) {
            document.getElementById('modal-title').textContent = 'Sửa cấu hình: ' + w.name;
            document.getElementById('modal-desc').textContent = 'Cập nhật domain được phép, prompt AI hoặc giới hạn câu hỏi trong ngày.';
            document.getElementById('modal-submit').textContent = 'Lưu thay đổi';
            form.action = @json(url('/admin/widgets')) + '/' + w.id;
            document.getElementById('form-method').value = 'PUT';
            document.getElementById('active-row').style.display = 'flex';
            document.getElementById('f-advanced').open = false;

            document.getElementById('f-name').value = w.name || '';
            document.getElementById('f-domains').value = w.allowed_domains || '';
            document.getElementById('f-prompt').value = w.system_prompt || '';
            document.getElementById('f-effort').value = w.reasoning_effort || 'low';
            document.getElementById('f-limit').value = w.daily_limit ?? 500;
            document.getElementById('f-localhost').checked = !!w.allow_localhost;
            document.getElementById('f-active').checked = !!w.is_active;
            document.getElementById('f-bot-name').value = w.bot_name || 'Trợ lý AI';
            document.getElementById('f-color').value = w.primary_color || '#2563eb';
            document.getElementById('f-welcome').value = w.welcome_message || 'Xin chào! Tôi có thể giúp gì cho bạn hôm nay?';
            document.getElementById('f-position').value = w.position === 'bottom-left' ? 'bottom-left' : 'bottom-right';

            syncPreview();
            modal.showModal();
        }

        function closeModal() { modal.close(); }

        modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
        logModal.addEventListener('click', function (e) { if (e.target === logModal) logModal.close(); });
        logModal.addEventListener('close', function () { flowChartClearTimers('log'); });

        function switchLogModalTab(tab) {
            document.querySelectorAll('[data-log-tab]').forEach(function (btn) {
                var active = btn.getAttribute('data-log-tab') === tab;
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            document.querySelectorAll('[data-log-panel]').forEach(function (panel) {
                if (panel.getAttribute('data-log-panel') === tab) {
                    panel.removeAttribute('hidden');
                } else {
                    panel.setAttribute('hidden', '');
                }
            });
        }

        function parseSatekJsonString(raw) {
            if (typeof raw !== 'string') return null;
            var t = raw.trim();
            if (!t.startsWith('{')) return null;
            try {
                var obj = JSON.parse(t);
                if (!obj || typeof obj !== 'object' || !('reply' in obj)) return null;
                if (!('name' in obj) && !('phone' in obj) && !('summary' in obj)) return null;
                var norm = function (v) {
                    if (typeof v !== 'string') return null;
                    var s = v.trim();
                    return (!s || /^(null|none|n\/a)$/i.test(s)) ? null : s;
                };
                return {
                    reply: typeof obj.reply === 'string' ? obj.reply.trim() : String(obj.reply || ''),
                    name: norm(obj.name),
                    phone: norm(obj.phone),
                    summary: norm(obj.summary)
                };
            } catch (e) {
                return null;
            }
        }

        function extractSystemMemorySections(systemText) {
            if (!systemText) return '';
            var blocks = [];
            var knownMatch = systemText.match(/#\s*THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT[\s\S]*?(?=\n#\s|\n<[a-z_]+>|$)/i);
            if (knownMatch && knownMatch[0]) blocks.push(knownMatch[0].trim());
            var sumMatch = systemText.match(/#\s*TÓM TẮT CUỘC TRÒ CHUYỆN TRƯỚC ĐÓ[\s\S]*?(?=\n#\s|\n<[a-z_]+>|$)/i);
            if (sumMatch && sumMatch[0]) blocks.push(sumMatch[0].trim());
            return blocks.join('\n\n');
        }

        function splitReasoningDiagnostics(raw) {
            if (!raw || typeof raw !== 'string') return { tags: [], thought: '' };
            var tags = [];
            var thoughtLines = [];
            raw.split(/\r?\n/).forEach(function (line) {
                var trimmed = line.trim();
                if (!trimmed) return;
                if (trimmed.startsWith('[') && trimmed.endsWith(']')) {
                    tags.push(trimmed.slice(1, -1));
                } else {
                    thoughtLines.push(line);
                }
            });
            return { tags: tags, thought: thoughtLines.join('\n').trim() };
        }

        function renderDiagnosticPills(container, tags) {
            container.innerHTML = '';
            tags.forEach(function (tag) {
                var pill = document.createElement('span');
                var isGuard = /Guard|blocked|abstained|Shield/i.test(tag);
                var isFast = /FastRouter|FAQ cache/i.test(tag);
                pill.className = 'pill ' + (isGuard ? 'pill-warn' : (isFast ? 'pill-ok' : 'pill-cf'));
                pill.style.fontSize = '11px';
                pill.textContent = tag;
                container.appendChild(pill);
            });
        }

        function flattenMsgContent(content) {
            if (typeof content === 'string') return content;
            if (!Array.isArray(content)) return JSON.stringify(content, null, 2);
            return content.map(function (part) {
                if (typeof part === 'string') return part;
                if (part && typeof part.text === 'string') return part.text;
                if (part && part.type === 'image_url') return '[Hình ảnh đính kèm]';
                return JSON.stringify(part);
            }).join('\n');
        }

        function switchLogContextSubTab(sub) {
            document.querySelectorAll('[data-log-ctx-tab]').forEach(function (btn) {
                var active = btn.getAttribute('data-log-ctx-tab') === sub;
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            document.querySelectorAll('[data-log-ctx-panel]').forEach(function (panel) {
                if (panel.getAttribute('data-log-ctx-panel') === sub) {
                    panel.removeAttribute('hidden');
                } else {
                    panel.setAttribute('hidden', '');
                }
            });
        }

        function renderLogSynonymSection(synGroups) {
            if (!Array.isArray(synGroups) || !synGroups.length) return '';
            return '<div class="rag-dd-section"><span class="rag-dd-title">Từ đồng nghĩa ngữ nghĩa được nhận diện &amp; tô vàng</span>'
                + '<div class="rag-dd-item"><div class="rag-dd-item-body" style="display:flex;flex-direction:column;gap:6px;">'
                + synGroups.map(function (g) {
                    return '<div><strong>' + ragEsc(g.matched_phrase || '') + '</strong> → '
                        + (g.terms || []).map(function (t) { return '<mark class="rag-hl-syn">' + ragEsc(t) + '</mark>'; }).join(' · ')
                        + '</div>';
                }).join('')
                + '<div class="f-hint" style="font-size:11.5px;">Chú thích: <mark class="rag-hl">từ gốc câu hỏi</mark> · <mark class="rag-hl-syn">từ đồng nghĩa ngữ nghĩa</mark></div>'
                + '</div></div></div>';
        }

        function renderLogContextTab(log, lastUserText, fullSystem) {
            var phpEl = document.getElementById('log-ctx-panel-php');
            var m3El = document.getElementById('log-ctx-panel-m3');
            var llmEl = document.getElementById('log-ctx-panel-llm');
            var phpBtn = document.getElementById('log-ctx-btn-php');
            var m3Btn = document.getElementById('log-ctx-btn-m3');
            var llmBtn = document.getElementById('log-ctx-btn-llm');
            if (!phpEl || !m3El || !llmEl) return;

            var trace = log.pipeline_trace && typeof log.pipeline_trace === 'object' ? log.pipeline_trace : null;
            var steps = trace && Array.isArray(trace.steps) ? trace.steps : [];
            var f5Step = steps.find(function (s) { return s && s.id === 'F5'; }) || null;
            var f5Meta = (f5Step && f5Step.details && typeof f5Step.details === 'object')
                ? f5Step.details
                : ((f5Step && f5Step.meta && typeof f5Step.meta === 'object') ? f5Step.meta : {});
            var ctxDbg = f5Meta.context_debug && typeof f5Meta.context_debug === 'object' ? f5Meta.context_debug : null;
            var keyLabel = String(log.cf_key || '');
            var isFastPath = /^(shield:|cache:|router:)/.test(keyLabel);

            var query = (ctxDbg && ctxDbg.query) ? String(ctxDbg.query) : String(lastUserText || '');
            var synGroups = (ctxDbg && Array.isArray(ctxDbg.synonym_groups)) ? ctxDbg.synonym_groups : [];
            var synTerms = (ctxDbg && Array.isArray(ctxDbg.synonym_highlights)) ? ctxDbg.synonym_highlights : [];
            var synHtml = renderLogSynonymSection(synGroups);

            // 1. Sub-tab PHP RAG
            var phpRag = ctxDbg && ctxDbg.php_rag ? ctxDbg.php_rag : null;
            var pickedChunks = phpRag && Array.isArray(phpRag.picked_chunks) ? phpRag.picked_chunks : [];
            var pickedQna = phpRag && Array.isArray(phpRag.picked_qna) ? phpRag.picked_qna : [];
            if (phpBtn) phpBtn.textContent = 'PHP RAG' + (pickedChunks.length ? (' (' + pickedChunks.length + ' đoạn)') : '');

            var phpParts = [];
            if (isFastPath) {
                phpParts.push('<div class="rag-dd-section"><div class="rag-dd-item"><div class="rag-dd-item-body"><strong>0 đoạn · Dừng sớm 0đ tại ' + ragEsc(keyLabel) + '.</strong> Không cần nạp kho kiến thức vào PHP RAG.</div></div></div>');
            } else if (f5Meta.is_out_of_scope) {
                phpParts.push('<div class="rag-dd-section"><div class="rag-dd-item"><div class="rag-dd-item-body"><strong>Chế độ Lite (Ngoài chủ đề):</strong> F5 chỉ gửi mục lục ngắn (&lt;catalog_index&gt;) cho AI Nhẹ, không gửi đoạn tài liệu nặng nào.</div></div></div>');
            } else if (phpRag) {
                phpParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Truy vấn &amp; Nén PHP RAG (F5)</span>'
                    + '<div class="rag-dd-item"><div class="rag-dd-item-body">'
                    + '<strong>Câu truy vấn BM25:</strong> ' + ragEsc(ctxDbg.retrieval_query || query)
                    + '\n<strong>Chế độ:</strong> ' + ragEsc(phpRag.mode || f5Meta.mode || 'hybrid')
                    + (f5Meta.original_tokens ? (' · <strong>Nén:</strong> ' + Number(f5Meta.original_tokens).toLocaleString('vi-VN') + ' → ' + Number(f5Meta.compressed_tokens || 0).toLocaleString('vi-VN') + ' tok (-' + (f5Meta.saved_percent || 0) + '%)') : '')
                    + (f5Meta.pruned_files ? (' · <strong>File prune:</strong> ' + ragEsc(f5Meta.pruned_files)) : '')
                    + '</div></div></div>');
                if (synHtml) phpParts.push(synHtml);

                if (pickedChunks.length) {
                    phpParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Đoạn tài liệu PHP RAG đã chọn (' + pickedChunks.length + ' đoạn)</span>'
                        + pickedChunks.map(function (c) {
                            return '<div class="rag-dd-item">'
                                + '<div class="rag-dd-item-head">'
                                +   '<strong style="font-size:13px;color:var(--grey-900);">#' + c.rank + ' · ' + ragHighlightText(c.title || c.source, query, synTerms) + '</strong>'
                                +   '<span class="f-hint mono" style="font-size:11.5px;">BM25 ' + Number(c.bm25_score || 0).toFixed(2) + (c.cosine != null ? (' · Cosine ' + Number(c.cosine).toFixed(3)) : '') + '</span>'
                                + '</div>'
                                + '<div class="rag-dd-item-body">' + ragHighlightText(c.content || '', query, synTerms) + '</div>'
                                + '<div class="f-hint mono" style="font-size:11px;">Nguồn: ' + ragEsc(c.source || '') + ' (' + (c.chars || 0) + ' ký tự)</div>'
                                + '</div>';
                        }).join('') + '</div>');
                }
                if (pickedQna.length) {
                    phpParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Q&amp;A khớp đưa vào ngữ cảnh (' + pickedQna.length + ' câu)</span>'
                        + pickedQna.map(function (qa, idx) {
                            return '<div class="rag-dd-item">'
                                + '<strong style="font-size:13px;color:var(--grey-900);">Q' + (idx + 1) + ': ' + ragHighlightText(qa.question || '', query, synTerms) + '</strong>'
                                + '<div class="rag-dd-item-body">' + ragHighlightText(qa.answer || '', query, synTerms) + '</div>'
                                + '</div>';
                        }).join('') + '</div>');
                }
            } else {
                phpParts.push('<div class="rag-dd-section"><div class="rag-dd-item"><div class="rag-dd-item-body">Lượt hội thoại cũ này chưa lưu bảng chi tiết PHP RAG (hoặc kho nhỏ nên gửi thẳng nguyên văn). Xem ngữ cảnh thực tế đã gửi ở tab con <strong>Luna / LLM</strong>.</div></div></div>');
            }
            phpEl.innerHTML = phpParts.join('');

            // 2. Sub-tab BGE-M3
            var bge = ctxDbg && ctxDbg.bge_m3 ? ctxDbg.bge_m3 : null;
            var bgeTop = bge && Array.isArray(bge.top_chunks) ? bge.top_chunks : [];
            var bgeNeu = bge ? Number(bge.neurons || 0) : 0;
            var bgeNeuFmt = bgeNeu > 0 ? bgeNeu.toFixed(4).replace(/\.?0+$/, '') : '0';
            if (m3Btn) m3Btn.textContent = 'BGE-M3' + (bgeTop.length ? (' (' + bgeNeuFmt + ' neu · ' + bgeTop.length + ')') : '');

            var m3Parts = [];
            if (isFastPath || f5Meta.is_out_of_scope) {
                m3Parts.push('<div class="rag-dd-section"><div class="rag-dd-item"><div class="rag-dd-item-body"><strong>0 Neurons · Không gọi BGE-M3.</strong> ' + (isFastPath ? ('Dừng sớm tại ' + ragEsc(keyLabel) + '.') : 'Câu hỏi ngoài chủ đề (Lite Context) nên bỏ qua bước nhúng vector BGE-M3.') + '</div></div></div>');
            } else if (bge) {
                m3Parts.push('<div class="rag-dd-section"><span class="rag-dd-title">Chi phí &amp; Cache Cloudflare @cf/baai/bge-m3</span>'
                    + '<div class="rag-dd-item"><div class="rag-dd-item-body">'
                    + '<strong>Số Neurons tiêu tốn:</strong> ' + bgeNeuFmt + ' Neurons (' + (bge.api_calls || 0) + ' lần gọi CF · ' + (bge.input_tokens || 0) + ' input tok)'
                    + '\n<strong>Trúng Cache:</strong> ' + (bge.chunk_cache_hits || 0) + ' đoạn trong MySQL (ai_chunk_embeddings) · ' + (bge.query_cache_hits || 0) + ' cache câu hỏi (10 phút)'
                    + (bge.key_name ? ('\n<strong>Key CF đã dùng:</strong> ' + ragEsc(bge.key_name)) : '')
                    + (bge.top_dense_sim != null ? ('\n<strong>Độ tương đồng ngữ nghĩa cao nhất (Top Cosine):</strong> ' + Number(bge.top_dense_sim).toFixed(3)) : '\n<strong>Trạng thái:</strong> Chưa có vector Cosine ở lượt này')
                    + '</div></div></div>');
                if (synHtml) m3Parts.push(synHtml);

                if (bgeTop.length) {
                    m3Parts.push('<div class="rag-dd-section"><span class="rag-dd-title">Xếp hạng riêng của BGE-M3 theo điểm ngữ nghĩa (Cosine)</span>'
                        + bgeTop.map(function (c) {
                            var badge = c.in_final
                                ? '<span class="pill pill-ok" style="font-size:11px;">Vào Top cuối</span>'
                                : '<span class="pill pill-neutral" style="font-size:11px;">Ngoài Top cuối</span>';
                            return '<div class="rag-dd-item">'
                                + '<div class="rag-dd-item-head">'
                                +   '<strong style="font-size:13px;color:var(--grey-900);">#' + c.rank + ' · ' + ragHighlightText(c.title || c.source, query, synTerms) + '</strong>'
                                +   '<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">'
                                +     '<span class="f-hint mono" style="font-size:11.5px;font-weight:700;color:var(--primary-700);">Cosine ' + Number(c.cosine || 0).toFixed(3) + '</span>'
                                +     '<span class="f-hint mono" style="font-size:11px;">(BM25 ' + Number(c.bm25_score || 0).toFixed(2) + ')</span>'
                                +     badge
                                +   '</div>'
                                + '</div>'
                                + '<div class="rag-dd-item-body">' + ragHighlightText(c.content || '', query, synTerms) + '</div>'
                                + '<div class="f-hint mono" style="font-size:11px;">Nguồn: ' + ragEsc(c.source || '') + ' (' + (c.chars || 0) + ' ký tự)</div>'
                                + '</div>';
                        }).join('') + '</div>');
                }
            } else {
                m3Parts.push('<div class="rag-dd-section"><div class="rag-dd-item"><div class="rag-dd-item-body">Chưa có dữ liệu xếp hạng BGE-M3 (log cũ trước khi nâng cấp ghi chi tiết ngữ cảnh, hoặc kho nhỏ không chạy nén F5).</div></div></div>');
            }
            m3El.innerHTML = m3Parts.join('');

            // 3. Sub-tab Luna / LLM Context
            var isLuna = /^LUNA/i.test(keyLabel) || (log.model && String(log.model).toLowerCase().indexOf('luna') !== -1);
            var llmShortLabel = isFastPath ? 'LLM (0đ)' : (isLuna ? 'Luna' : (log.model && !String(log.model).startsWith('@cf/') ? 'Groq' : 'Cloudflare'));
            if (llmBtn) llmBtn.textContent = llmShortLabel + (log.total_tokens ? (' (' + Number(log.total_tokens).toLocaleString('en-US') + ' tok)') : '');

            var llmParts = [];
            if (isFastPath) {
                llmParts.push('<div class="rag-dd-section"><div class="rag-dd-item"><div class="rag-dd-item-body"><strong>Không gọi Luna / LLM (0 token · 0đ).</strong> Hệ thống trả lời tức thì tại nhánh <code class="inline-code">' + ragEsc(keyLabel) + '</code>.</div></div></div>');
            } else {
                var effectiveSys = (f5Meta && typeof f5Meta.llm_system_prompt === 'string' && f5Meta.llm_system_prompt.trim() !== '')
                    ? f5Meta.llm_system_prompt
                    : String(fullSystem || '');
                llmParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Thông số ngữ cảnh gửi lên ' + ragEsc(llmShortLabel) + '</span>'
                    + '<div class="rag-dd-item"><div class="rag-dd-item-body">'
                    + '<strong>Model:</strong> ' + ragEsc(log.model || '—') + ' · <strong>Key:</strong> ' + ragEsc(keyLabel || '—')
                    + (f5Meta.llm_tier ? (' · <strong>Tầng:</strong> ' + ragEsc(f5Meta.llm_tier)) : '')
                    + (f5Meta.llm_routing_reason ? (' (' + ragEsc(f5Meta.llm_routing_reason) + ')') : '')
                    + '\n<strong>Tokens:</strong> Input ' + Number(log.prompt_tokens || 0).toLocaleString('en-US') + ' · Output ' + Number(log.completion_tokens || 0).toLocaleString('en-US') + ' · Tổng ' + Number(log.total_tokens || 0).toLocaleString('en-US')
                    + ' · <strong>Tốc độ:</strong> ' + Number(log.duration_ms || 0).toLocaleString('en-US') + ' ms'
                    + '</div></div></div>');
                if (synHtml) llmParts.push(synHtml);

                if (effectiveSys) {
                    var isCompressedPrompt = !!(f5Meta && f5Meta.llm_system_prompt);
                    llmParts.push('<div class="rag-dd-section"><span class="rag-dd-title">'
                        + (isCompressedPrompt ? 'System Prompt thực tế đã nén F5 gửi lên ' + ragEsc(llmShortLabel) : 'System Prompt gửi lên ' + ragEsc(llmShortLabel))
                        + ' (' + effectiveSys.length.toLocaleString('vi-VN') + ' ký tự)</span>'
                        + '<div class="rag-dd-item"><div class="rag-dd-item-body" style="max-height:360px;overflow-y:auto;">'
                        + ragHighlightText(effectiveSys, query, synTerms)
                        + '</div></div></div>');
                }
            }
            llmEl.innerHTML = llmParts.join('');

            // Auto-select most informative sub-tab
            switchLogContextSubTab(pickedChunks.length ? 'php' : (bgeTop.length ? 'm3' : 'llm'));
        }

        function openLogModal(log) {
            document.getElementById('log-modal-title').textContent = 'Hội thoại #' + log.id + ' · ' + log.source;
            var metaParts = [
                log.time_vn ? ('VN: ' + log.time_vn) : null,
                'Key: ' + log.cf_key,
                'Status: ' + log.status_code,
                log.total_tokens ? ('Tokens: ' + log.total_tokens + ' (' + (log.prompt_tokens || 0) + ' in / ' + (log.completion_tokens || 0) + ' out)') : null,
                log.neurons !== null ? ('Neurons: ' + Number(log.neurons).toFixed(2)) : null,
                'Latency: ' + log.duration_ms + ' ms'
            ].filter(Boolean);
            document.getElementById('log-modal-meta').textContent = metaParts.join(' · ');

            var msgs = Array.isArray(log.messages) ? log.messages : [];
            var systemTexts = [];
            var convoMsgs = [];
            var lastUserText = '';

            msgs.forEach(function (m) {
                var role = (m && m.role) ? String(m.role).toLowerCase() : 'user';
                var txt = flattenMsgContent(m ? m.content : '');
                if (role === 'system' || role === 'developer') {
                    if (txt.trim()) systemTexts.push(txt.trim());
                } else {
                    convoMsgs.push({ role: role, text: txt });
                    if (role === 'user' && txt.trim()) lastUserText = txt.trim();
                }
            });

            var fullSystem = systemTexts.join('\n\n');
            var inputMemory = extractSystemMemorySections(fullSystem);

            var satek = log.satek || parseSatekJsonString(log.response_text || '');
            var schemaPill = document.getElementById('log-schema-pill');
            var satekWrap = document.getElementById('log-satek-wrap');
            var plainNotice = document.getElementById('log-plain-notice');

            if (satek) {
                schemaPill.className = 'pill pill-ok';
                schemaPill.textContent = 'JSON 4 trường';
                satekWrap.removeAttribute('hidden');
                plainNotice.setAttribute('hidden', '');

                document.getElementById('log-val-name').textContent = satek.name || '—';
                document.getElementById('log-val-phone').textContent = satek.phone || '—';
                var sumText = satek.summary || '— (Chưa có tóm tắt)';
                document.getElementById('log-val-summary').textContent = sumText;

                var copySumBtn = document.getElementById('log-copy-summary');
                copySumBtn.hidden = !satek.summary;
                copySumBtn.onclick = function () { copyText(satek.summary || '', copySumBtn); };

                var prevWrap = document.getElementById('log-prev-summary-wrap');
                var prevEl = document.getElementById('log-val-prev-summary');
                var sumStatusPill = document.getElementById('log-summary-status-pill');
                var prevSumMatch = fullSystem.match(/#\s*TÓM TẮT CUỘC TRÒ CHUYỆN TRƯỚC ĐÓ\s*\r?\n([\s\S]*?)(?=\n#\s|\n<[a-z_]+>|$)/i);
                var prevSum = prevSumMatch && prevSumMatch[1] ? prevSumMatch[1].trim() : '';
                var currSum = (satek.summary || '').trim();
                if (!prevSum && currSum) {
                    sumStatusPill.className = 'pill pill-ok';
                    sumStatusPill.textContent = 'Mới tạo';
                    sumStatusPill.removeAttribute('hidden');
                } else if (prevSum && currSum && prevSum === currSum) {
                    sumStatusPill.className = 'pill pill-neutral';
                    sumStatusPill.textContent = 'Không đổi (không dup)';
                    sumStatusPill.removeAttribute('hidden');
                } else if (prevSum && currSum) {
                    sumStatusPill.className = 'pill pill-info';
                    sumStatusPill.textContent = 'Đã cập nhật';
                    sumStatusPill.removeAttribute('hidden');
                } else {
                    sumStatusPill.setAttribute('hidden', '');
                }
                if (prevSum && prevSum !== currSum) {
                    prevEl.textContent = prevSum;
                    prevWrap.open = false;
                    prevWrap.removeAttribute('hidden');
                } else {
                    prevWrap.open = false;
                    prevWrap.setAttribute('hidden', '');
                }
            } else {
                schemaPill.className = 'pill pill-neutral';
                schemaPill.textContent = 'Text thuần';
                satekWrap.setAttribute('hidden', '');
                plainNotice.removeAttribute('hidden');
            }

            var latestQWrap = document.getElementById('log-latest-q-wrap');
            if (lastUserText) {
                latestQWrap.removeAttribute('hidden');
                document.getElementById('log-latest-q').textContent = lastUserText;
            } else {
                latestQWrap.setAttribute('hidden', '');
            }

            var cleanReply = (satek && satek.reply) ? satek.reply : (log.response_text || '(Không có nội dung phản hồi)');
            document.getElementById('log-modal-reply').textContent = cleanReply;
            var copyReplyBtn = document.getElementById('log-copy-reply');
            copyReplyBtn.onclick = function () { copyText(cleanReply, copyReplyBtn); };

            // Tab 1b: Đoạn chat đầy đủ (Full visual messenger thread: lịch sử User/Bot + câu trả lời lượt này)
            var chatStage = document.getElementById('log-chat-stage');
            var chatCountEl = document.getElementById('log-tab-chat-count');
            var chatCopyBtn = document.getElementById('log-copy-full-chat');
            var chatHintEl = document.getElementById('log-chat-summary-hint');
            if (chatStage) {
                var escChat = function (s) {
                    return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                };
                var chatBubbles = [];
                var plainTranscript = [];
                var turnCounter = 0;

                convoMsgs.forEach(function (item, idx) {
                    var isLastUserTurn = item.role === 'user' && idx === convoMsgs.length - 1;
                    var parsedTurn = item.role === 'assistant' ? parseSatekJsonString(item.text) : null;
                    var txt = (parsedTurn && parsedTurn.reply) ? parsedTurn.reply : item.text;
                    turnCounter++;

                    if (item.role === 'user') {
                        var uLabel = isLastUserTurn ? 'Khách · Lượt này' : ('Khách · Lượt ' + Math.ceil(turnCounter / 2));
                        chatBubbles.push('<div class="rule-chat-row is-user">'
                            + '<div class="rule-chat-meta">' + escChat(uLabel) + '</div>'
                            + '<div class="rule-chat-bubble">' + escChat(txt) + '</div>'
                            + '</div>');
                        plainTranscript.push('Khách: ' + txt);
                    } else {
                        chatBubbles.push('<div class="rule-chat-row is-bot">'
                            + '<div class="rule-chat-meta">Bot · Lượt trước</div>'
                            + '<div class="rule-chat-bubble">' + escChat(txt) + '</div>'
                            + '</div>');
                        plainTranscript.push('Bot: ' + txt);
                    }
                });

                var f6StepChat = (log.pipeline_trace && Array.isArray(log.pipeline_trace.steps))
                    ? log.pipeline_trace.steps.find(function (s) { return s && s.id === 'F6'; })
                    : null;
                var f6Det = (f6StepChat && f6StepChat.details) ? f6StepChat.details : {};
                var cachedChip = Number(f6Det.cached_tokens || 0) > 0 ? (' · Cached ' + Number(f6Det.cached_tokens).toLocaleString('en-US')) : '';
                var sysTone = Number(log.status_code || 200) !== 200 ? 'err' : (/^(?:shield|cache|router):/i.test(String(log.cf_key || '')) ? 'ok' : 'cf');
                var sysLabel = Number(log.status_code || 200) !== 200
                    ? ('✕ Lỗi HTTP ' + log.status_code + ' · ' + Number(log.duration_ms || 0).toLocaleString('en-US') + ' ms')
                    : ((log.cf_key || 'AI') + ' · ' + Number(log.duration_ms || 0).toLocaleString('en-US') + ' ms · ' + Number(log.total_tokens || 0).toLocaleString('en-US') + ' tok' + cachedChip);
                chatBubbles.push('<div class="rule-chat-sys tone-' + sysTone + '">' + escChat(sysLabel) + '</div>');

                var finalBotText = log.error_message && !log.response_text ? ('Lỗi: ' + log.error_message) : cleanReply;
                chatBubbles.push('<div class="rule-chat-row is-bot">'
                    + '<div class="rule-chat-meta">Bot trả lời · ' + escChat(log.time_vn || '') + '</div>'
                    + '<div class="rule-chat-bubble">' + escChat(finalBotText) + '</div>'
                    + '</div>');
                plainTranscript.push('Bot: ' + finalBotText);

                chatStage.innerHTML = chatBubbles.join('');
                if (chatCountEl) chatCountEl.textContent = String(convoMsgs.length + 1);
                if (chatHintEl) {
                    var leadInfo = (satek && (satek.name || satek.phone))
                        ? (' · Lead: ' + [satek.name, satek.phone].filter(Boolean).join(' · '))
                        : '';
                    chatHintEl.textContent = 'Tổng ' + (convoMsgs.length + 1) + ' tin nhắn trong phiên hội thoại' + leadInfo;
                }
                if (chatCopyBtn) {
                    var fullTextToCopy = plainTranscript.join('\n\n');
                    chatCopyBtn.onclick = function () { copyText(fullTextToCopy, chatCopyBtn); };
                }
            }

            // Tab 2: Messages (User/Assistant first, System Prompt collapsed)
            document.getElementById('log-tab-msg-count').textContent = String(msgs.length);

            var inputMemBox = document.getElementById('log-input-memory-box');
            if (inputMemory) {
                inputMemBox.removeAttribute('hidden');
                document.getElementById('log-input-memory-text').textContent = inputMemory;
            } else {
                inputMemBox.setAttribute('hidden', '');
            }

            var msgsContainer = document.getElementById('log-modal-messages');
            msgsContainer.innerHTML = '';
            if (convoMsgs.length > 0) {
                convoMsgs.forEach(function (item, index) {
                    var box = document.createElement('div');
                    box.className = 'msg-item' + (item.role === 'assistant' ? ' is-assistant' : '');

                    var roleEl = document.createElement('div');
                    roleEl.className = 'msg-item-role';
                    var leftRole = document.createElement('span');
                    leftRole.textContent = item.role + ' #' + (index + 1);
                    roleEl.appendChild(leftRole);
                    box.appendChild(roleEl);

                    var parsedTurn = item.role === 'assistant' ? parseSatekJsonString(item.text) : null;
                    var contentEl = document.createElement('div');
                    contentEl.textContent = (parsedTurn && parsedTurn.reply) ? parsedTurn.reply : item.text;
                    box.appendChild(contentEl);

                    if (parsedTurn && (parsedTurn.name || parsedTurn.phone || parsedTurn.summary)) {
                        var sub = document.createElement('div');
                        sub.className = 'msg-item-submeta';
                        var parts = [];
                        if (parsedTurn.name || parsedTurn.phone) {
                            parts.push('Lead: ' + [parsedTurn.name, parsedTurn.phone].filter(Boolean).join(' · '));
                        }
                        if (parsedTurn.summary) {
                            parts.push('Summary: ' + parsedTurn.summary);
                        }
                        sub.textContent = parts.join(' | ');
                        box.appendChild(sub);
                    }

                    msgsContainer.appendChild(box);
                });
            } else {
                var emptyBox = document.createElement('div');
                emptyBox.className = 'msg-item';
                emptyBox.textContent = msgs.length === 0 ? '(Log cũ trước khi bật lưu nội dung)' : '(Request chỉ chứa System Prompt)';
                msgsContainer.appendChild(emptyBox);
            }

            var sysDetails = document.getElementById('log-system-details');
            if (fullSystem) {
                sysDetails.removeAttribute('hidden');
                sysDetails.open = false;
                document.getElementById('log-system-summary-label').textContent = 'System Prompt đầy đủ (' + fullSystem.length.toLocaleString('en-US') + ' ký tự)';
                document.getElementById('log-modal-system').textContent = fullSystem;
                var copySysBtn = document.getElementById('log-copy-system');
                copySysBtn.onclick = function () { copyText(fullSystem, copySysBtn); };
            } else {
                sysDetails.setAttribute('hidden', '');
            }

            // Tab 3: Reasoning & Raw JSON + Gateway diagnostic pills on Tab 1 & Tab 3
            var parsedDiag = splitReasoningDiagnostics(log.reasoning_text || '');
            var diagSummaryWrap = document.getElementById('log-diag-summary-wrap');
            var diagTab3Wrap = document.getElementById('log-diag-tab3-wrap');
            if (parsedDiag.tags.length > 0) {
                renderDiagnosticPills(document.getElementById('log-diag-summary-pills'), parsedDiag.tags);
                renderDiagnosticPills(document.getElementById('log-diag-tab3-pills'), parsedDiag.tags);
                diagSummaryWrap.removeAttribute('hidden');
                diagTab3Wrap.removeAttribute('hidden');
            } else {
                diagSummaryWrap.setAttribute('hidden', '');
                diagTab3Wrap.setAttribute('hidden', '');
            }

            var errDot = document.getElementById('log-tab-err-dot');
            var eWrap = document.getElementById('log-error-wrap');
            if (log.error_message) {
                eWrap.removeAttribute('hidden');
                errDot.removeAttribute('hidden');
                document.getElementById('log-modal-error').textContent = log.error_message;
            } else {
                eWrap.setAttribute('hidden', '');
                errDot.setAttribute('hidden', '');
            }

            document.getElementById('log-modal-reasoning').textContent = parsedDiag.thought
                || (parsedDiag.tags.length > 0 ? '(Model không xuất CoT riêng — xem chẩn đoán Pipeline ở trên)' : '(Không có reasoning/chẩn đoán riêng ở lượt này)');

            var rawText = log.response_text || '(Trống)';
            var prettyRaw = rawText;
            if (typeof rawText === 'string' && rawText.trim().startsWith('{')) {
                try { prettyRaw = JSON.stringify(JSON.parse(rawText), null, 2); } catch (e) {}
            }
            document.getElementById('log-modal-raw').textContent = prettyRaw;
            var copyRawBtn = document.getElementById('log-copy-raw');
            copyRawBtn.onclick = function () { copyText(prettyRaw, copyRawBtn); };

            // Tab Sơ đồ F0 -> F8 + Tab Ngữ cảnh AI (PHP RAG / BGE-M3 / Luna)
            renderLogFlowTab(log, lastUserText);
            renderLogContextTab(log, lastUserText, fullSystem);

            switchLogModalTab('summary');
            logModal.showModal();
        }

        function fmtVnd(n) {
            return Math.round(Number(n || 0)).toLocaleString('vi-VN') + 'đ';
        }

        function updatePoolQuotaWidgets(usage) {
            if (!usage || typeof usage !== 'object') return;
            var freePct = Number(usage.free_percent !== undefined ? usage.free_percent : (usage.percent || 0));
            var clampedFree = Math.max(0, Math.min(100, freePct));
            var freeBarClass = 'prog-fill' + (freePct >= 100 ? ' is-full' : (freePct >= 75 ? ' is-warn' : ''));
            var hasLuna = Number(usage.luna_keys || 0) > 0;
            var isProd = usage.strategy === 'prod' || Boolean(usage.is_prod_luna);

            if (!hasLuna) {
                var sqPct = document.getElementById('sq-overall-pct');
                if (sqPct) sqPct.textContent = freePct + '%';
                var sqBar = document.getElementById('sq-overall-bar');
                if (sqBar) { sqBar.style.width = clampedFree + '%'; sqBar.className = freeBarClass; }
            }

            var cfPct = 0;
            if (Number(usage.cloudflare_keys || 0) > 0) {
                var neuUsed = Number(usage.neurons_used || 0);
                var neuLimit = Number(usage.neurons_limit || 0);
                cfPct = usage.cloudflare_percent !== undefined
                    ? Number(usage.cloudflare_percent || 0)
                    : (neuLimit > 0 ? Math.min(100, Math.round((neuUsed / neuLimit) * 10000) / 100) : 0);
                var sqCfNeu = document.getElementById('sq-cf-neu');
                if (sqCfNeu) sqCfNeu.innerHTML = '<strong>' + neuUsed.toLocaleString('en-US', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '</strong> / ' + neuLimit.toLocaleString('en-US') + ' neu';
                var sqCfPct = document.getElementById('sq-cf-pct');
                if (sqCfPct) sqCfPct.textContent = cfPct + '%';
                var sqCfBar = document.getElementById('sq-cf-bar');
                if (sqCfBar) sqCfBar.style.width = Math.max(0, Math.min(100, cfPct)) + '%';
            }

            var groqPct = 0;
            if (Number(usage.groq_keys || 0) > 0) {
                var tokUsed = Number(usage.groq_tokens_used || 0).toLocaleString('en-US');
                var tokLimit = Number(usage.groq_tokens_limit || 0).toLocaleString('en-US');
                var reqUsed = Number(usage.groq_used || 0).toLocaleString('en-US');
                groqPct = Number(usage.groq_percent || 0);
                var sqGroqTok = document.getElementById('sq-groq-tok');
                if (sqGroqTok) sqGroqTok.innerHTML = '<strong>' + tokUsed + '</strong> / ' + tokLimit + ' tok · ' + reqUsed + ' req';
                var sqGroqPct = document.getElementById('sq-groq-pct');
                if (sqGroqPct) sqGroqPct.textContent = groqPct + '%';
                var sqGroqBar = document.getElementById('sq-groq-bar');
                if (sqGroqBar) sqGroqBar.style.width = Math.max(0, Math.min(100, groqPct)) + '%';
            }

            var lunaPct = Number(usage.luna_percent || 0);
            var lunaCostVnd = Number(usage.luna_cost_vnd || 0);
            var lunaCostUsd = Number(usage.luna_cost_usd || 0);
            var lunaBudgetVnd = Number(usage.luna_budget_vnd || 127500);
            var lunaBudgetUsd = Number(usage.luna_budget_usd || 5);
            var lunaRemainVnd = Number(usage.luna_remaining_vnd || Math.max(0, lunaBudgetVnd - lunaCostVnd));
            var lunaVndPerReq = Number(usage.luna_vnd_per_request || 0);

            if (hasLuna) {
                var lunaUsdStr = lunaCostUsd < 0.01 ? lunaCostUsd.toFixed(4) : lunaCostUsd.toFixed(2);
                var lunaClamped = lunaPct > 0 ? Math.max(1.5, Math.min(100, lunaPct)) : 0;
                var lunaBarClass = 'prog-fill' + (lunaPct >= 100 ? ' is-full' : (lunaPct >= 75 ? ' is-warn' : ''));

                var sqLunaVnd = document.getElementById('sq-luna-vnd');
                if (sqLunaVnd) sqLunaVnd.textContent = '~' + fmtVnd(lunaCostVnd);
                var sqLunaCap = document.getElementById('sq-luna-cap');
                if (sqLunaCap) sqLunaCap.textContent = '/ ' + fmtVnd(lunaBudgetVnd);
                var sqLunaPct = document.getElementById('sq-luna-pct');
                if (sqLunaPct) sqLunaPct.textContent = lunaPct + '%';
                var sqLunaBar = document.getElementById('sq-luna-bar');
                if (sqLunaBar) { sqLunaBar.style.width = lunaClamped + '%'; sqLunaBar.className = lunaBarClass; }
                var sqLunaRemain = document.getElementById('sq-luna-remain');
                if (sqLunaRemain) sqLunaRemain.textContent = 'Còn ~' + fmtVnd(lunaRemainVnd);
            }

            var kpiPct = document.getElementById('kpi-pool-pct');
            var kpiPill = document.getElementById('kpi-pool-pill');
            var kpiBar = document.getElementById('kpi-pool-bar');
            var kpiSub = document.getElementById('kpi-pool-sub');
            var mobilePill = document.getElementById('mobile-pool-pill');

            if (hasLuna && isProd) {
                var lunaBarW = lunaPct > 0 ? Math.max(1.5, Math.min(100, lunaPct)) : 0;
                if (kpiPct) kpiPct.textContent = '~' + fmtVnd(lunaCostVnd);
                if (kpiPill) kpiPill.textContent = lunaPct + '%';
                if (kpiBar) { kpiBar.style.width = lunaBarW + '%'; kpiBar.className = 'prog-fill' + (lunaPct >= 100 ? ' is-full' : (lunaPct >= 75 ? ' is-warn' : '')); }
                if (kpiSub) kpiSub.textContent = 'Còn ~' + fmtVnd(lunaRemainVnd) + ' · Chỉnh ngân sách ›';
                if (mobilePill) mobilePill.textContent = 'Luna ~' + fmtVnd(lunaCostVnd);
            } else {
                if (kpiPct) kpiPct.textContent = freePct + '%';
                if (kpiPill) kpiPill.textContent = freePct + '%';
                if (kpiBar) { kpiBar.style.width = clampedFree + '%'; kpiBar.className = freeBarClass; }
                var parts = [];
                if (Number(usage.cloudflare_keys || 0) > 0) parts.push('CF ' + cfPct + '%');
                if (Number(usage.groq_keys || 0) > 0) parts.push('Groq ' + groqPct + '%');
                if (hasLuna) parts.push('Luna ~' + fmtVnd(lunaCostVnd));
                if (kpiSub && parts.length > 0) kpiSub.textContent = parts.join(' · ');
                if (mobilePill) mobilePill.textContent = 'Pool ' + freePct + '%';
            }
        }

        // === Tab: Quy chuẩn & Lưu trữ — Single-Table Sub-Tabs + Chat Example Popup + 0ms Live Rule Tester ===
        var activeRuleDemoPayload = null;

        function openRuleDemoModal(demo) {
            var dlg = document.getElementById('rule-demo-modal');
            if (!dlg || !demo) return;
            activeRuleDemoPayload = demo;

            var toneMap = { err: 'pill-err', ok: 'pill-ok', warn: 'pill-warn', cf: 'pill-cf', luna: 'pill-luna' };
            var badgeEl = document.getElementById('rule-demo-badge');
            var titleEl = document.getElementById('rule-demo-title');
            var chatEl = document.getElementById('rule-demo-chat');
            var noteEl = document.getElementById('rule-demo-note');
            var tryBtn = document.getElementById('rule-demo-try-btn');

            if (badgeEl) {
                badgeEl.className = 'pill ' + (toneMap[demo.tone] || 'pill-neutral');
                badgeEl.textContent = demo.badge || 'Ví dụ';
            }
            if (titleEl) titleEl.textContent = demo.title || 'Ví dụ đoạn chat';

            var esc = function (s) {
                return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            };

            if (chatEl) {
                var msgs = Array.isArray(demo.messages) ? demo.messages : [];
                chatEl.innerHTML = msgs.map(function (m) {
                    if (m.role === 'system') {
                        return '<div class="rule-chat-sys tone-' + esc(m.tone || demo.tone || 'cf') + '">' + esc(m.text) + '</div>';
                    }
                    var cls = m.role === 'user' ? 'is-user' : 'is-bot';
                    var metaHtml = m.meta ? '<div class="rule-chat-meta">' + esc(m.meta) + '</div>' : '';
                    return '<div class="rule-chat-row ' + cls + '">'
                        + metaHtml
                        + '<div class="rule-chat-bubble">' + esc(m.text) + '</div>'
                        + '</div>';
                }).join('');
            }

            if (noteEl) {
                noteEl.textContent = demo.note || '';
                noteEl.hidden = !demo.note;
            }
            if (tryBtn) {
                tryBtn.hidden = !demo.test_input;
            }

            if (typeof dlg.showModal === 'function') {
                dlg.showModal();
            }
        }

        function runRuleDemoInTester() {
            var dlg = document.getElementById('rule-demo-modal');
            if (dlg && dlg.open) dlg.close();
            if (!activeRuleDemoPayload || !activeRuleDemoPayload.test_input) return;
            switchRulesSubTab('tester');
            if (typeof window.fillRulesPreset === 'function') {
                window.fillRulesPreset(activeRuleDemoPayload.test_input, !!activeRuleDemoPayload.test_media);
            }
        }

        (function initRuleDemoBackdrop() {
            var dlg = document.getElementById('rule-demo-modal');
            if (dlg) {
                dlg.addEventListener('click', function (e) {
                    if (e.target === dlg) dlg.close();
                });
            }
            var cDlg = document.getElementById('const-detail-modal');
            if (cDlg) {
                cDlg.addEventListener('click', function (e) {
                    if (e.target === cDlg) cDlg.close();
                });
            }
        })();

        function openConstDetailModal(item) {
            var dlg = document.getElementById('const-detail-modal');
            if (!dlg || !item) return;

            var esc = function (s) {
                return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            };

            var keyEl = document.getElementById('const-detail-key');
            var statusEl = document.getElementById('const-detail-status');
            var sourceEl = document.getElementById('const-detail-source');
            var titleEl = document.getElementById('const-detail-title');
            var whyEl = document.getElementById('const-detail-why');
            var itemsWrap = document.getElementById('const-detail-items-wrap');
            var itemsCount = document.getElementById('const-detail-items-count');
            var itemsBody = document.getElementById('const-detail-items-body');
            var demoWrap = document.getElementById('const-detail-demo-wrap');
            var demoBadge = document.getElementById('const-detail-demo-badge');
            var demoChat = document.getElementById('const-detail-demo-chat');

            if (keyEl) keyEl.textContent = item.key || '';
            if (statusEl) {
                var on = item.enabled !== false;
                statusEl.className = 'pill ' + (on ? 'pill-ok' : 'pill-neutral');
                statusEl.textContent = on ? '● Đang bật' : '● Đang tắt';
            }
            if (sourceEl) sourceEl.textContent = item.source ? ('Nguồn: ' + item.source) : '';
            if (titleEl) titleEl.textContent = item.title || 'Chi tiết hằng số';
            if (whyEl) whyEl.textContent = item.why || item.desc || '';

            var items = Array.isArray(item.items) ? item.items : [];
            if (itemsWrap && itemsBody) {
                if (items.length > 0) {
                    itemsWrap.hidden = false;
                    if (itemsCount) itemsCount.textContent = items.length + ' mục';

                    if (item.items_type === 'pairs') {
                        var hdrs = Array.isArray(item.items_headers) ? item.items_headers : ['Giá trị gốc', 'Giá trị sau chuẩn hóa'];
                        itemsBody.innerHTML = '<div class="const-pairs-wrap"><table class="const-pairs-table"><thead><tr>'
                            + '<th style="width:42px;text-align:center;">#</th>'
                            + '<th>' + esc(hdrs[0]) + '</th>'
                            + '<th style="width:28px;text-align:center;">→</th>'
                            + '<th>' + esc(hdrs[1]) + '</th>'
                            + '</tr></thead><tbody>'
                            + items.map(function (p, i) {
                                return '<tr>'
                                    + '<td class="num" style="text-align:center;color:var(--grey-400);font-weight:600;">' + (i + 1) + '</td>'
                                    + '<td class="mono" style="font-weight:600;color:var(--grey-800);">' + esc(p.left) + '</td>'
                                    + '<td style="text-align:center;color:var(--grey-400);">→</td>'
                                    + '<td class="mono" style="font-weight:700;color:var(--primary-700);">' + esc(p.right) + '</td>'
                                    + '</tr>';
                            }).join('')
                            + '</tbody></table></div>';
                    } else if (item.items_type === 'chips') {
                        itemsBody.innerHTML = '<div class="const-chips-grid">'
                            + items.map(function (v, i) {
                                return '<span class="const-chip"><span class="const-chip-idx num">' + (i + 1) + '.</span><span class="mono">' + esc(v) + '</span></span>';
                            }).join('')
                            + '</div>';
                    } else {
                        itemsBody.innerHTML = '<ul class="const-bullets-box">'
                            + items.map(function (v) { return '<li>' + esc(v) + '</li>'; }).join('')
                            + '</ul>';
                    }
                } else {
                    itemsWrap.hidden = true;
                    itemsBody.innerHTML = '';
                }
            }

            if (demoWrap && demoChat) {
                var demo = item.demo && Array.isArray(item.demo.messages) && item.demo.messages.length ? item.demo : null;
                if (demo) {
                    var toneMap = { err: 'pill-err', ok: 'pill-ok', warn: 'pill-warn', cf: 'pill-cf', luna: 'pill-luna' };
                    if (demoBadge) {
                        demoBadge.className = 'pill ' + (toneMap[demo.tone] || 'pill-neutral');
                        demoBadge.textContent = demo.badge || 'Ví dụ';
                    }
                    demoChat.innerHTML = demo.messages.map(function (m) {
                        if (m.role === 'system') {
                            return '<div class="rule-chat-sys tone-' + esc(m.tone || demo.tone || 'cf') + '">' + esc(m.text) + '</div>';
                        }
                        var cls = m.role === 'user' ? 'is-user' : 'is-bot';
                        var metaHtml = m.meta ? '<div class="rule-chat-meta">' + esc(m.meta) + '</div>' : '';
                        return '<div class="rule-chat-row ' + cls + '">'
                            + metaHtml
                            + '<div class="rule-chat-bubble">' + esc(m.text) + '</div>'
                            + '</div>';
                    }).join('');
                    demoWrap.hidden = false;
                } else {
                    demoWrap.hidden = true;
                    demoChat.innerHTML = '';
                }
            }

            if (typeof dlg.showModal === 'function') {
                dlg.showModal();
            }
        }

        function switchRulesSubTab(sub) {
            document.querySelectorAll('[data-rules-sub]').forEach(function (btn) {
                var active = btn.getAttribute('data-rules-sub') === sub;
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            document.querySelectorAll('[data-rules-panel]').forEach(function (panel) {
                if (panel.getAttribute('data-rules-panel') === sub) {
                    panel.removeAttribute('hidden');
                } else {
                    panel.setAttribute('hidden', '');
                }
            });
        }

        function switchConstantsSubTab(sub) {
            document.querySelectorAll('[data-const-sub]').forEach(function (btn) {
                var active = btn.getAttribute('data-const-sub') === sub;
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            document.querySelectorAll('[data-const-panel]').forEach(function (panel) {
                if (panel.getAttribute('data-const-panel') === sub) {
                    panel.removeAttribute('hidden');
                } else {
                    panel.setAttribute('hidden', '');
                }
            });
        }

        function filterSynonymTable(query) {
            var q = String(query || '').trim().toLowerCase();
            var rows = document.querySelectorAll('#const-syn-tbody tr[data-syn-row]');
            var shown = 0;
            rows.forEach(function (tr) {
                var hay = tr.getAttribute('data-syn-row') || '';
                var match = q === '' || hay.indexOf(q) !== -1;
                tr.style.display = match ? '' : 'none';
                if (match) shown++;
            });
            var cnt = document.getElementById('const-syn-count');
            if (cnt) {
                cnt.textContent = shown + ' / ' + rows.length + ' nhóm';
            }
        }

        (function initRulesTester() {
            var input = document.getElementById('rules-test-input');
            var counter = document.getElementById('rules-char-counter');
            var maxLimit = {{ (int) config('cloudflare.max_user_message_chars', 1500) }};

            function updateCounter() {
                if (!input || !counter) return;
                var len = input.value.length;
                counter.textContent = len.toLocaleString('vi-VN') + ' / ' + maxLimit.toLocaleString('vi-VN') + ' ký tự';
                counter.style.color = len > maxLimit ? 'var(--err-fg)' : 'var(--grey-500)';
                counter.style.fontWeight = len > maxLimit ? '700' : '400';
            }

            if (input) {
                input.addEventListener('input', updateCounter);
                input.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        runRulesTester();
                    }
                });
                updateCounter();
            }

            window.fillRulesPreset = function (text, hasMedia) {
                if (!input) return;
                input.value = text;
                var mediaCb = document.getElementById('rules-test-media');
                if (mediaCb) mediaCb.checked = !!hasMedia;
                updateCounter();
                runRulesTester();
            };
        })();

        function runRulesTester() {
            var input = document.getElementById('rules-test-input');
            var mediaCb = document.getElementById('rules-test-media');
            var btn = document.getElementById('rules-test-btn');
            var errBox = document.getElementById('rules-test-error');
            var resBox = document.getElementById('rules-test-result');
            if (!input || !btn) return;

            var msg = input.value || '';
            var hasMedia = !!(mediaCb && mediaCb.checked);
            if (errBox) { errBox.hidden = true; errBox.textContent = ''; }

            btn.disabled = true;
            var prevBtnText = btn.textContent;
            btn.textContent = 'Đang quét...';

            fetch(@json(route('admin.rules.test')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': @json(csrf_token())
                },
                body: JSON.stringify({ message: msg, has_media: hasMedia })
            })
            .then(function (r) {
                return r.json().then(function (data) { return { ok: r.ok, data: data }; });
            })
            .then(function (res) {
                if (!res.ok || !res.data || !res.data.ok) {
                    if (errBox) {
                        errBox.textContent = (res.data && res.data.message) ? res.data.message : 'Không thể kiểm tra câu hỏi này.';
                        errBox.hidden = false;
                    }
                    if (resBox) resBox.hidden = true;
                    return;
                }

                var d = res.data;
                var v = d.verdict || {};

                var statusClass = 'is-pass';
                var pillClass = 'pill-cf';
                if (v.status === 'blocked') { statusClass = 'is-blocked'; pillClass = 'pill-err'; }
                else if (v.status === 'fast') { statusClass = 'is-fast'; pillClass = 'pill-ok'; }
                else if (v.status === 'normalize') { statusClass = 'is-normalize'; pillClass = 'pill-warn'; }

                resBox.className = 'rules-verdict ' + statusClass;
                var pillEl = document.getElementById('rules-verdict-pill');
                if (pillEl) { pillEl.className = 'pill ' + pillClass; pillEl.textContent = v.stage || 'F1–F4'; }
                var titleEl = document.getElementById('rules-verdict-title');
                if (titleEl) titleEl.textContent = v.title || '';
                var reasonEl = document.getElementById('rules-verdict-reason');
                if (reasonEl) reasonEl.textContent = v.reason || '';
                var msEl = document.getElementById('rules-verdict-ms');
                if (msEl) msEl.textContent = (d.elapsed_ms ?? 0) + ' ms · 0 tok · ' + (d.language || 'VI');

                var replyWrap = document.getElementById('rules-reply-wrap');
                var replyLabel = document.getElementById('rules-reply-label');
                var replyText = document.getElementById('rules-reply-text');
                if (replyWrap && replyText) {
                    if (d.bot_reply) {
                        if (replyLabel) replyLabel.textContent = d.bot_reply_label || 'Phản hồi gửi khách (0đ)';
                        replyText.textContent = d.bot_reply;
                        replyWrap.hidden = false;
                    } else {
                        replyWrap.hidden = true;
                    }
                }
                resBox.hidden = false;
            })
            .catch(function () {
                if (errBox) {
                    errBox.textContent = 'Lỗi kết nối khi gọi bộ kiểm thử 0ms.';
                    errBox.hidden = false;
                }
            })
            .finally(function () {
                btn.disabled = false;
                btn.textContent = prevBtnText;
            });
        }

        /* ================= PHP RAG LAB (?tab=rag) ================= */
        function switchRagSubTab(sub) {
            document.querySelectorAll('[data-rag-sub]').forEach(function (btn) {
                var active = btn.getAttribute('data-rag-sub') === sub;
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            document.querySelectorAll('[data-rag-panel]').forEach(function (panel) {
                if (panel.getAttribute('data-rag-panel') === sub) panel.removeAttribute('hidden');
                else panel.setAttribute('hidden', '');
            });
        }

        var ragLastTestedQuestion = '';
        var ragLastTopSnippet = '';
        var ragActiveEngine = 'php';

        function setRagEngine(engine) {
            ragActiveEngine = (engine === 'php_bge_m3') ? 'php_bge_m3' : 'php';
            document.querySelectorAll('[data-rag-engine]').forEach(function (btn) {
                btn.setAttribute('aria-pressed', btn.getAttribute('data-rag-engine') === ragActiveEngine ? 'true' : 'false');
            });
            var dot = document.getElementById('rag-engine-dot');
            var desc = document.getElementById('rag-engine-desc');
            var hint = document.getElementById('rag-engine-hint');
            if (ragActiveEngine === 'php_bge_m3') {
                if (dot) dot.className = 'rules-mode-dot is-luna';
                if (desc) desc.innerHTML = '<strong>PHP RAG + BGE-M3</strong> — kết hợp tìm ngữ nghĩa Cloudflare <code>@cf/baai/bge-m3</code> (hiển thị chính xác số Neurons tốn, không gọi LLM/Reranker)';
                if (hint) hint.textContent = 'Gọi @cf/baai/bge-m3 (~0,03 Neurons/lượt, cache vector DB/10p) · không gọi LLM';
            } else {
                if (dot) dot.className = 'rules-mode-dot is-free';
                if (desc) desc.innerHTML = '<strong>Thuần PHP RAG (0 Neurons)</strong> — không gọi Cloudflare, Groq hay Luna';
                if (hint) hint.textContent = 'Chạy 100% CPU PHP · không tốn quota Cloudflare/Groq/Luna';
            }
        }

        function ragToggleCustomKb() {
            var wrap = document.getElementById('rag-custom-kb-wrap');
            var btn = document.getElementById('rag-toggle-custom-btn');
            var ta = document.getElementById('rag-custom-kb');
            if (!wrap) return;
            var willShow = wrap.hidden;
            wrap.hidden = !willShow;
            if (btn) btn.textContent = willShow ? 'Ẩn ô tự nhập' : 'Dán nội dung tự nhập';
            if (!willShow && ta) ta.value = '';
            if (willShow && ta) ta.focus();
        }

        function ragSyncHistoryVisibility() {
            var wrap = document.getElementById('rag-history-wrap');
            var list = document.getElementById('rag-history-list');
            if (!wrap || !list) return;
            wrap.hidden = list.children.length === 0;
        }

        function ragAddHistoryRow(role, content) {
            var list = document.getElementById('rag-history-list');
            if (!list) return;
            var row = document.createElement('div');
            row.className = 'rag-history-item';

            var sel = document.createElement('select');
            sel.className = 'input-well';
            sel.innerHTML = '<option value="user">Khách hỏi</option><option value="assistant">Bot đáp</option>';
            sel.value = role === 'assistant' ? 'assistant' : 'user';

            var inp = document.createElement('input');
            inp.type = 'text';
            inp.className = 'input-well';
            inp.placeholder = role === 'assistant' ? 'Bot vừa trả lời...' : 'Khách đã hỏi...';
            inp.value = content || '';

            var del = document.createElement('button');
            del.type = 'button';
            del.className = 'btn btn-ghost btn-sm';
            del.textContent = '×';
            del.title = 'Xóa lượt này';
            del.onclick = function () { row.remove(); ragSyncHistoryVisibility(); };

            row.appendChild(sel);
            row.appendChild(inp);
            row.appendChild(del);
            list.appendChild(row);
            ragSyncHistoryVisibility();
        }

        function ragClearHistory() {
            var list = document.getElementById('rag-history-list');
            if (list) list.innerHTML = '';
            ragSyncHistoryVisibility();
        }

        function ragCollectHistory() {
            var list = document.getElementById('rag-history-list');
            if (!list) return [];
            var turns = [];
            list.querySelectorAll('.rag-history-item').forEach(function (row) {
                var sel = row.querySelector('select');
                var inp = row.querySelector('input');
                var val = inp ? inp.value.trim() : '';
                if (val !== '') {
                    turns.push({ role: sel ? sel.value : 'user', content: val });
                }
            });
            return turns;
        }

        function ragPinLastTurnToHistory() {
            if (!ragLastTestedQuestion) return;
            ragAddHistoryRow('user', ragLastTestedQuestion);
            if (ragLastTopSnippet) {
                ragAddHistoryRow('assistant', ragLastTopSnippet);
            }
            var inp = document.getElementById('rag-question-input');
            if (inp) {
                inp.value = 'Còn gói cao hơn thì sao?';
                inp.focus();
            }
        }

        function onRagProfileChange() {
            var errBox = document.getElementById('rag-test-error');
            if (errBox) errBox.hidden = true;
        }

        function fillRagPreset(question, history) {
            ragClearHistory();
            if (Array.isArray(history)) {
                history.forEach(function (t) { ragAddHistoryRow(t.role, t.content); });
            }
            var inp = document.getElementById('rag-question-input');
            if (inp) inp.value = question || '';
            runRagLabTest();
        }

        (function initRagInput() {
            var inp = document.getElementById('rag-question-input');
            if (inp) {
                inp.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        runRagLabTest();
                    }
                });
            }
        })();

        function ragEsc(str) {
            return String(str == null ? '' : str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function ragNormalizeWithMap(str) {
            var normChars = [];
            var map = [];
            for (var i = 0; i < str.length; i++) {
                var ch = str[i];
                var folded = ch.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[đĐ]/g, 'd').toLowerCase();
                for (var k = 0; k < folded.length; k++) {
                    normChars.push(folded[k]);
                    map.push(i);
                }
            }
            return { norm: normChars.join(''), map: map };
        }

        function ragIsWordChar(ch) {
            return /[a-z0-9]/.test(ch || '');
        }

        function ragHighlightText(text, query, synonymTerms) {
            var raw = String(text == null ? '' : text);
            var q = String(query || '').trim();
            var syns = Array.isArray(synonymTerms) ? synonymTerms : [];
            if (!raw || (!q && !syns.length)) return ragEsc(raw);

            var stop = { cho:1, hoi:1, minh:1, ben:1, ban:1, shop:1, nao:1, sao:1, the:1, nay:1, kia:1, bao:1, nhieu:1, co:1, khong:1, la:1, cua:1, va:1, voi:1, cac:1, goi:1, loai:1, mot:1, hay:1, duoc:1, toi:1, em:1, anh:1, chi:1, dich:1, vu:1 };
            var fold = function (s) {
                return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[đĐ]/g, 'd').toLowerCase().trim();
            };

            var terms = [];
            var seen = {};
            // 1. Add semantic synonym phrases first (longest first so "web hosting" wraps before "hosting")
            syns.forEach(function (s) {
                var f = fold(s);
                if (f.length >= 3 && !seen[f]) {
                    seen[f] = true;
                    terms.push({ needle: f, kind: 'syn' });
                }
            });
            // 2. Add direct query words
            q.split(/[\s,.;:?!()\/\\\-]+/).forEach(function (w) {
                var f = fold(w);
                if (f.length >= 2 && !stop[f] && !seen[f]) {
                    seen[f] = true;
                    terms.push({ needle: f, kind: 'exact' });
                }
            });

            if (!terms.length) return ragEsc(raw);
            terms.sort(function (a, b) { return b.needle.length - a.needle.length; });

            var indexed = ragNormalizeWithMap(raw);
            var norm = indexed.norm;
            var map = indexed.map;
            var ranges = [];

            terms.forEach(function (t) {
                var needle = t.needle;
                var pos = 0;
                while (pos < norm.length) {
                    var idx = norm.indexOf(needle, pos);
                    if (idx === -1) break;
                    var endIdx = idx + needle.length;
                    var leftOk = idx === 0 || !ragIsWordChar(norm[idx - 1]);
                    var rightOk = endIdx >= norm.length || !ragIsWordChar(norm[endIdx]);
                    if (leftOk && rightOk) {
                        var origStart = map[idx];
                        var origEnd = map[endIdx - 1] + 1;
                        ranges.push({ start: origStart, end: origEnd, kind: t.kind });
                    }
                    pos = idx + 1;
                }
            });

            if (!ranges.length) return ragEsc(raw);

            // Sort by start asc, then longer span first, and keep non-overlapping spans
            ranges.sort(function (a, b) {
                if (a.start !== b.start) return a.start - b.start;
                return (b.end - b.start) - (a.end - a.start);
            });
            var picked = [];
            var cursor = 0;
            ranges.forEach(function (r) {
                if (r.start >= cursor) {
                    picked.push(r);
                    cursor = r.end;
                }
            });

            var out = '';
            var last = 0;
            picked.forEach(function (r) {
                if (r.start > last) out += ragEsc(raw.slice(last, r.start));
                var cls = r.kind === 'syn' ? 'rag-hl-syn' : 'rag-hl';
                var ttl = r.kind === 'syn' ? ' title="Từ đồng nghĩa ngữ nghĩa"' : '';
                out += '<mark class="' + cls + '"' + ttl + '>' + ragEsc(raw.slice(r.start, r.end)) + '</mark>';
                last = r.end;
            });
            if (last < raw.length) out += ragEsc(raw.slice(last));
            return out;
        }

        function switchRagDdTab(tab) {
            document.querySelectorAll('[data-rag-dd-tab]').forEach(function (btn) {
                var active = btn.getAttribute('data-rag-dd-tab') === tab;
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            document.querySelectorAll('[data-rag-dd-panel]').forEach(function (panel) {
                if (panel.getAttribute('data-rag-dd-panel') === tab) panel.removeAttribute('hidden');
                else panel.setAttribute('hidden', '');
            });
        }

        function ragEnableBgeAndRerun() {
            setRagEngine('php_bge_m3');
            runRagLabTest();
        }

        function ragToggleDocBody(btn) {
            var card = btn.closest('.rag-doc-card');
            if (!card) return;
            var body = card.querySelector('.rag-doc-body');
            if (!body) return;
            var clamped = body.classList.toggle('is-clamped');
            btn.textContent = clamped ? 'Xem đầy đủ ▾' : 'Thu gọn ▴';
        }

        function runRagLabTest() {
            var qEl = document.getElementById('rag-question-input');
            var btn = document.getElementById('rag-test-btn');
            var errBox = document.getElementById('rag-test-error');
            var outBox = document.getElementById('rag-xray-result');
            if (!qEl || !btn) return;

            var question = (qEl.value || '').trim();
            if (!question) {
                if (errBox) { errBox.textContent = 'Vui lòng nhập câu hỏi cần kiểm tra.'; errBox.hidden = false; }
                return;
            }
            if (errBox) { errBox.hidden = true; errBox.textContent = ''; }

            var profSel = document.getElementById('rag-profile-select');
            var customKbEl = document.getElementById('rag-custom-kb');

            btn.disabled = true;
            var prevTxt = btn.textContent;
            btn.textContent = 'Đang chạy...';

            fetch(@json(route('admin.rag.test')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': @json(csrf_token())
                },
                body: JSON.stringify({
                    profile_id: profSel && profSel.value ? Number(profSel.value) : null,
                    custom_kb: customKbEl ? customKbEl.value : '',
                    question: question,
                    engine: ragActiveEngine,
                    max_chunks: 3,
                    max_qna: 2,
                    history: ragCollectHistory()
                })
            })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
            .then(function (res) {
                if (!res.ok || !res.data || !res.data.ok) {
                    if (errBox) {
                        errBox.textContent = (res.data && res.data.message) ? res.data.message : 'Không thể chạy kiểm tra lúc này.';
                        errBox.hidden = false;
                    }
                    return;
                }

                var d = res.data;
                var rt = d.routing || {};
                var xr = d.query_xray || {};
                var bge = d.bge_m3 || {};
                var picked = Array.isArray(d.picked_chunks) ? d.picked_chunks : [];
                var phpRanked = Array.isArray(d.php_ranked_chunks) ? d.php_ranked_chunks : [];
                var bgeRanked = Array.isArray(d.bge_ranked_chunks) ? d.bge_ranked_chunks : [];
                var runners = Array.isArray(d.runner_up_chunks) ? d.runner_up_chunks : [];
                var qnas = Array.isArray(d.picked_qna) ? d.picked_qna : [];
                var synGroups = Array.isArray(xr.synonym_groups) ? xr.synonym_groups : [];
                var synTerms = Array.isArray(xr.synonym_highlights) ? xr.synonym_highlights : [];
                var status = rt.status || 'in_scope';
                var neuUsed = Number(d.neurons_used || 0);
                var neuFmt = neuUsed > 0 ? neuUsed.toFixed(4).replace(/\.?0+$/, '') : '0';

                if (d.pool_usage && typeof updatePoolQuotaWidgets === 'function') {
                    updatePoolQuotaWidgets(d.pool_usage);
                }

                ragLastTestedQuestion = question;
                ragLastTopSnippet = picked.length ? String(picked[0].clean_content || picked[0].content || '').slice(0, 140) : '';

                // 1. Single Dropdown Summary (real F1 / F2 / Out-of-Scope Lite / In-Scope) + Explicit Neurons Pill
                var banner = document.getElementById('rag-verdict-banner');
                var pill = document.getElementById('rag-verdict-pill');
                var neuPill = document.getElementById('rag-neuron-pill');
                var headlineEl = document.getElementById('rag-summary-headline');
                var subEl = document.getElementById('rag-summary-sub');
                var ddEl = document.getElementById('rag-all-dropdown');
                var ddBody = document.getElementById('rag-dropdown-body');
                var followBtn = document.getElementById('rag-followup-btn');

                var bannerCls = 'is-in-scope';
                var pillCls = 'pill-cf';
                if (status === 'fast_path') { bannerCls = 'is-fast'; pillCls = 'pill-ok'; }
                else if (status === 'out_of_scope') { bannerCls = 'is-oos'; pillCls = 'pill-warn'; }
                else if (status === 'blocked') { bannerCls = 'is-blocked'; pillCls = 'pill-err'; }

                banner.className = 'card rag-dropdown-card ' + bannerCls;
                pill.className = 'pill ' + pillCls;
                pill.textContent = rt.stage || 'F5 → F6a';
                if (neuPill) {
                    if (neuUsed > 0) {
                        neuPill.className = 'pill pill-cf num';
                        neuPill.textContent = neuFmt + ' Neurons (BGE-M3)';
                    } else if (bge.enabled && bge.active) {
                        neuPill.className = 'pill pill-ok num';
                        neuPill.textContent = '0 Neurons (Cache BGE-M3)';
                    } else {
                        neuPill.className = 'pill pill-ok num';
                        neuPill.textContent = '0 Neurons';
                    }
                }
                headlineEl.textContent = rt.title || 'Toàn bộ thông tin RAG lấy ra';
                subEl.textContent = (rt.subtitle || '') + (d.source_label ? (' · ' + d.source_label) : '');
                if (followBtn) followBtn.hidden = (status !== 'in_scope');
                if (ddEl) ddEl.open = false;

                // 2. Build 2 Clean Sub-Tabs inside the Dropdown: [Tab 1: PHP RAG] | [Tab 2: BGE-M3]
                var phpParts = [];
                phpParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Định tuyến &amp; Truy vấn PHP RAG (0 Neurons)</span>'
                    + '<div class="rag-dd-item"><div class="rag-dd-item-body">'
                    + '<strong>Nhánh thực tế:</strong> ' + ragEsc(rt.stage || '') + ' → <strong>' + ragEsc(rt.llm_target || '') + '</strong>'
                    + (xr.focused_clause ? ('\n<strong>Câu trọng tâm tách được:</strong> ' + ragEsc(xr.focused_clause)) : '')
                    + '\n<strong>Câu truy vấn BM25:</strong> ' + ragEsc(xr.retrieval_query || question)
                    + '</div></div></div>');

                if (status === 'fast_path' || status === 'blocked') {
                    phpParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Dữ liệu trích xuất</span>'
                        + '<div class="rag-dd-item"><div class="rag-dd-item-body"><strong>0 đoạn tài liệu · 0 Q&amp;A</strong> — hệ thống dừng sớm ngay tại ' + ragEsc(rt.stage || '') + ', không gửi file nào cho AI.</div></div></div>');
                } else if (status === 'out_of_scope') {
                    phpParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Mục lục ngắn (&lt;catalog_index&gt;) gửi AI Nhẹ — 0 đoạn tài liệu nặng</span>'
                        + '<div class="rag-dd-item"><div class="rag-dd-item-body">' + ragEsc(rt.catalog_preview || '(Kho chưa có mục lục)') + '</div></div></div>');
                } else {
                    if (picked.length) {
                        phpParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Tài liệu RAG lấy ra (' + picked.length + ' đoạn)</span>'
                            + picked.map(function (c) {
                                var bodyText = c.clean_content || c.content || '';
                                return '<div class="rag-dd-item">'
                                    + '<div class="rag-dd-item-head">'
                                    +   '<strong style="font-size:13.5px;color:var(--grey-900);">#' + c.rank + ' · ' + ragHighlightText(c.display_title || c.title || c.source, question, synTerms) + '</strong>'
                                    +   '<span class="f-hint mono" style="font-size:11.5px;">' + ragEsc(c.match_label || 'Liên quan') + ' · BM25 ' + c.bm25_score + '</span>'
                                    + '</div>'
                                    + '<div class="rag-dd-item-body">' + ragHighlightText(bodyText, question, synTerms) + '</div>'
                                    + '<div class="f-hint mono" style="font-size:11px;">Nguồn: ' + ragEsc(c.source) + ' (' + c.chars + ' ký tự)</div>'
                                    + '</div>';
                            }).join('') + '</div>');
                    }

                    if (qnas.length) {
                        phpParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Q&amp;A khớp (' + qnas.length + ' câu)</span>'
                            + qnas.map(function (qa, idx) {
                                return '<div class="rag-dd-item">'
                                    + '<strong style="font-size:13.5px;color:var(--grey-900);">Q' + (idx + 1) + ': ' + ragHighlightText(qa.question || '', question, synTerms) + '</strong>'
                                    + '<div class="rag-dd-item-body">' + ragHighlightText(qa.answer || '', question, synTerms) + '</div>'
                                    + '</div>';
                            }).join('') + '</div>');
                    }

                    var anchors = (xr.matched_skus || []).concat(xr.title_owners || []).concat(xr.rare_terms || []);
                    if (anchors.length) {
                        phpParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Từ khóa neo PHP đã dùng</span>'
                            + '<div class="rag-pill-row">' + anchors.slice(0, 12).map(function (t) {
                                return '<span class="pill pill-neutral mono" style="font-size:11.5px;">' + ragEsc(t) + '</span>';
                            }).join('') + '</div></div>');
                    }

                    if (runners.length) {
                        phpParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Các đoạn xếp sau theo BM25 (không chọn)</span>'
                            + '<div class="rag-dd-item"><div class="rag-dd-item-body mono" style="font-size:12px;">'
                            + runners.map(function (r) {
                                return '• ' + ragEsc(r.display_title || r.title) + ' (BM25 ' + r.bm25_score + ')';
                            }).join('\n')
                            + '</div></div></div>');
                    }
                }

                // Tab 2: Dedicated BGE-M3 Semantic Vector tab
                var bgeParts = [];
                if (!bge.enabled) {
                    bgeParts.push('<div class="rag-dd-section">'
                        + '<div class="rag-dd-item">'
                        +   '<div class="rag-dd-item-body"><strong>BGE-M3 chưa bật (0 Neurons).</strong> Bạn đang chạy chế độ <em>Thuần PHP RAG</em> nên không gọi Cloudflare <code>@cf/baai/bge-m3</code>.</div>'
                        +   '<div style="margin-top:6px;"><button type="button" class="btn btn-secondary btn-sm" onclick="ragEnableBgeAndRerun()">Bật PHP RAG + BGE-M3 và chạy lại câu này</button></div>'
                        + '</div></div>');
                } else if (status === 'fast_path' || status === 'blocked') {
                    bgeParts.push('<div class="rag-dd-section">'
                        + '<div class="rag-dd-item"><div class="rag-dd-item-body"><strong>0 Neurons · Không gọi BGE-M3.</strong> Câu hỏi đã dừng sớm ở ' + ragEsc(rt.stage || '') + ' trước khi vào tầng RAG.</div></div></div>');
                } else {
                    bgeParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Chi phí &amp; Cache Cloudflare @cf/baai/bge-m3</span>'
                        + '<div class="rag-dd-item"><div class="rag-dd-item-body">'
                        + '<strong>Số Neurons tiêu tốn:</strong> ' + neuFmt + ' Neurons (' + (bge.api_calls || 0) + ' lần gọi CF · ' + (bge.input_tokens || 0) + ' input tok)'
                        + '\n<strong>Trúng Cache:</strong> ' + (bge.chunk_cache_hits || 0) + ' đoạn trong MySQL (ai_chunk_embeddings) · ' + (bge.query_cache_hits || 0) + ' cache câu hỏi (10 phút)'
                        + (bge.key_name ? ('\n<strong>Key CF đã dùng:</strong> ' + ragEsc(bge.key_name)) : '')
                        + (bge.top_dense_sim != null ? ('\n<strong>Độ tương đồng ngữ nghĩa cao nhất (Top Cosine):</strong> ' + Number(bge.top_dense_sim).toFixed(3)) : '\n<strong>Trạng thái:</strong> Không có vector từ CF (fallback PHP thuần)')
                        + '</div></div></div>');

                    if (synGroups.length) {
                        bgeParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Từ đồng nghĩa ngữ nghĩa được nhận diện &amp; tô vàng</span>'
                            + '<div class="rag-dd-item">'
                            + '<div class="rag-dd-item-body" style="display:flex;flex-direction:column;gap:6px;">'
                            + synGroups.map(function (g) {
                                return '<div><strong>' + ragEsc(g.matched_phrase) + '</strong> → '
                                    + (g.terms || []).map(function (t) { return '<mark class="rag-hl-syn">' + ragEsc(t) + '</mark>'; }).join(' · ')
                                    + '</div>';
                            }).join('')
                            + '<div class="f-hint" style="font-size:11.5px;">Chú thích: <mark class="rag-hl">từ gốc câu hỏi</mark> · <mark class="rag-hl-syn">từ đồng nghĩa ngữ nghĩa</mark></div>'
                            + '</div></div></div>');
                    }

                    if (bgeRanked.length) {
                        bgeParts.push('<div class="rag-dd-section"><span class="rag-dd-title">Xếp hạng riêng của BGE-M3 theo điểm ngữ nghĩa (Cosine)</span>'
                            + bgeRanked.map(function (c) {
                                var bodyText = c.clean_content || c.preview || c.content || '';
                                var statusBadge = c.in_final
                                    ? '<span class="pill pill-ok" style="font-size:11px;">Vào Top cuối</span>'
                                    : '<span class="pill pill-neutral" style="font-size:11px;">Ngoài Top cuối</span>';
                                return '<div class="rag-dd-item">'
                                    + '<div class="rag-dd-item-head">'
                                    +   '<strong style="font-size:13.5px;color:var(--grey-900);">#' + c.rank + ' · ' + ragHighlightText(c.display_title || c.title || c.source, question, synTerms) + '</strong>'
                                    +   '<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">'
                                    +     '<span class="f-hint mono" style="font-size:11.5px;font-weight:700;color:var(--primary-700);">Cosine ' + Number(c.cosine || 0).toFixed(3) + '</span>'
                                    +     '<span class="f-hint mono" style="font-size:11px;">(BM25 ' + c.bm25_score + ')</span>'
                                    +     statusBadge
                                    +   '</div>'
                                    + '</div>'
                                    + '<div class="rag-dd-item-body">' + ragHighlightText(bodyText, question, synTerms) + '</div>'
                                    + '<div class="f-hint mono" style="font-size:11px;">Nguồn: ' + ragEsc(c.source) + ' (' + c.chars + ' ký tự)</div>'
                                    + '</div>';
                            }).join('') + '</div>');
                    } else {
                        bgeParts.push('<div class="rag-dd-section"><div class="rag-dd-item"><div class="rag-dd-item-body">Chưa có bảng điểm Cosine từ BGE-M3 (kiểm tra key CF hoặc chế độ fallback).</div></div></div>');
                    }
                }

                var phpTabLabel = 'PHP RAG (' + (status === 'in_scope' ? (picked.length + ' đoạn') : '0 đoạn') + ')';
                var bgeTabLabel = bge.enabled
                    ? ('BGE-M3 (' + neuFmt + ' neu' + (bgeRanked.length ? (' · ' + bgeRanked.length + ' đoạn') : '') + ')')
                    : 'BGE-M3 (Tắt · 0 neu)';

                ddBody.innerHTML = ''
                    + '<div class="rag-dd-tabs">'
                    +   '<div class="seg-group" role="tablist" aria-label="Tách dữ liệu PHP RAG và BGE-M3">'
                    +     '<button type="button" class="seg-btn" role="tab" data-rag-dd-tab="php" aria-pressed="true" aria-selected="true" onclick="switchRagDdTab(\'php\')">' + ragEsc(phpTabLabel) + '</button>'
                    +     '<button type="button" class="seg-btn" role="tab" data-rag-dd-tab="bge" aria-pressed="false" aria-selected="false" onclick="switchRagDdTab(\'bge\')">' + ragEsc(bgeTabLabel) + '</button>'
                    +   '</div>'
                    +   '<span class="f-hint">Bấm chuyển tab để so sánh riêng PHP RAG và BGE-M3</span>'
                    + '</div>'
                    + '<div class="rag-dd-panel" data-rag-dd-panel="php">' + phpParts.join('') + '</div>'
                    + '<div class="rag-dd-panel" data-rag-dd-panel="bge" hidden>' + bgeParts.join('') + '</div>';

                // 3. Render Clean Direct Answer Card (0 quota · thuần PHP)
                document.getElementById('rag-answer-source').textContent = rt.answer_source || 'Thuần PHP (0 quota)';
                var ansText = rt.direct_answer || rt.bot_reply || '';
                document.getElementById('rag-answer-body').innerHTML = (status === 'in_scope')
                    ? ragHighlightText(ansText, question, synTerms)
                    : ragEsc(ansText);

                outBox.hidden = false;
            })
            .catch(function () {
                if (errBox) { errBox.textContent = 'Lỗi kết nối khi gọi API kiểm tra PHP RAG.'; errBox.hidden = false; }
            })
            .finally(function () {
                btn.disabled = false;
                btn.textContent = prevTxt;
            });
        }

        function runRagLabBenchmark() {
            var btn = document.getElementById('rag-bench-btn');
            var errBox = document.getElementById('rag-bench-error');
            var emptyBox = document.getElementById('rag-bench-empty');
            var resBox = document.getElementById('rag-bench-result');
            if (!btn) return;

            if (errBox) { errBox.hidden = true; errBox.textContent = ''; }
            btn.disabled = true;
            var prevTxt = btn.textContent;
            btn.textContent = 'Đang chạy 36 case trên 50 chunks...';

            fetch(@json(route('admin.rag.benchmark')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': @json(csrf_token())
                },
                body: JSON.stringify({})
            })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
            .then(function (res) {
                if (!res.ok || !res.data || !res.data.ok) {
                    if (errBox) { errBox.textContent = 'Không thể chạy Stress Benchmark lúc này.'; errBox.hidden = false; }
                    return;
                }

                var d = res.data;
                var lat = d.latency_ms || {};
                document.getElementById('rag-b-rate').textContent = d.pass_rate_pct + '%';
                document.getElementById('rag-b-counts').textContent = d.passed + ' / ' + d.total_cases + ' câu đạt';
                document.getElementById('rag-b-p50').textContent = lat.p50 + ' ms';
                document.getElementById('rag-b-p95').textContent = 'p95: ' + lat.p95 + ' ms';
                document.getElementById('rag-b-kb').textContent = d.kb_chunks + ' file';
                document.getElementById('rag-b-base').textContent = 'Tổng ' + lat.total + ' ms (' + d.total_cases + ' câu)';

                var catTbody = document.getElementById('rag-b-cat-tbody');
                catTbody.innerHTML = (d.categories || []).map(function (c) {
                    var fillCls = c.pct >= 90 ? 'is-ok' : (c.pct >= 65 ? 'is-warn' : 'is-low');
                    return '<tr>'
                        + '<td style="font-weight:600;color:var(--grey-900);">' + ragEsc(c.label) + '</td>'
                        + '<td class="num" style="text-align:right;font-weight:700;">' + c.pass + ' / ' + c.total + '</td>'
                        + '<td><div style="display:flex;align-items:center;gap:10px;"><div class="rag-bar-track"><div class="rag-bar-fill ' + fillCls + '" style="width:' + c.pct + '%;"></div></div><span class="num" style="min-width:44px;text-align:right;font-weight:700;font-size:12.5px;">' + c.pct + '%</span></div></td>'
                        + '</tr>';
                }).join('');

                var failWrap = document.getElementById('rag-b-fail-wrap');
                var failTbody = document.getElementById('rag-b-fail-tbody');
                var fails = Array.isArray(d.failures) ? d.failures : [];
                if (fails.length) {
                    failTbody.innerHTML = fails.map(function (f) {
                        return '<tr>'
                            + '<td style="font-size:12px;color:var(--grey-700);">' + ragEsc(f.category) + '</td>'
                            + '<td style="font-size:12.5px;color:var(--grey-900);">' + ragEsc(f.query) + '</td>'
                            + '<td class="mono" style="font-size:11.5px;color:var(--err-fg);font-weight:600;">' + ragEsc(f.expected) + '</td>'
                            + '<td class="mono" style="font-size:11.5px;color:var(--grey-600);">' + ragEsc((f.picked || []).join(', ')) + '</td>'
                            + '</tr>';
                    }).join('');
                    failWrap.hidden = false;
                } else {
                    failWrap.hidden = true;
                }

                if (emptyBox) emptyBox.hidden = true;
                if (resBox) resBox.hidden = false;
            })
            .catch(function () {
                if (errBox) { errBox.textContent = 'Lỗi kết nối khi chạy Stress Benchmark.'; errBox.hidden = false; }
            })
            .finally(function () {
                btn.disabled = false;
                btn.textContent = prevTxt;
            });
        }

        var TONE_WARMTH_STATE = @json($toneWarmthSettings ?? ['enabled' => true, 'mode' => 'balanced']);
        var TONE_WARMTH_SAMPLES = @json($toneWarmthSamples ?? []);

        function switchWarmthTab(tab) {
            document.querySelectorAll('[data-tw-tab]').forEach(function (b) {
                b.setAttribute('aria-selected', b.getAttribute('data-tw-tab') === tab ? 'true' : 'false');
            });
            document.querySelectorAll('[data-tw-panel]').forEach(function (p) {
                if (p.getAttribute('data-tw-panel') === tab) {
                    p.removeAttribute('hidden');
                } else {
                    p.setAttribute('hidden', '');
                }
            });
        }

        function saveToneWarmthState(nextEnabled, nextMode) {
            var hint = document.getElementById('tw-save-hint');
            var pill = document.getElementById('tw-status-pill');
            var swText = document.getElementById('tw-switch-text');
            var swInput = document.getElementById('tw-enabled-switch');
            if (hint) hint.textContent = 'Đang lưu...';

            fetch(@json(route('admin.settings.tone_warmth')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': @json(csrf_token())
                },
                body: JSON.stringify({ enabled: !!nextEnabled, mode: nextMode })
            })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
            .then(function (res) {
                if (!res.ok || !res.data || !res.data.ok) {
                    if (hint) hint.textContent = 'Lỗi lưu cài đặt';
                    return;
                }
                var s = res.data.settings || { enabled: !!nextEnabled, mode: nextMode };
                TONE_WARMTH_STATE = s;
                if (swInput) {
                    swInput.checked = !!s.enabled;
                    swInput.setAttribute('aria-checked', s.enabled ? 'true' : 'false');
                }
                if (swText) swText.textContent = s.enabled ? 'Bật F7' : 'Tắt F7';
                if (pill) {
                    pill.textContent = s.enabled ? 'Đang bật' : 'Đang tắt';
                    pill.className = 'pill ' + (s.enabled ? 'pill-ok' : 'pill-neutral');
                }
                document.querySelectorAll('[data-tw-mode]').forEach(function (btn) {
                    btn.setAttribute('aria-pressed', btn.getAttribute('data-tw-mode') === s.mode ? 'true' : 'false');
                });
                if (hint) {
                    hint.textContent = 'Đã lưu ✓';
                    setTimeout(function () { if (hint.textContent === 'Đã lưu ✓') hint.textContent = ''; }, 1800);
                }
            })
            .catch(function () {
                if (hint) hint.textContent = 'Lỗi kết nối';
            });
        }

        function toggleToneWarmth(checked) {
            saveToneWarmthState(!!checked, TONE_WARMTH_STATE.mode || 'balanced');
        }

        function setToneWarmthMode(mode) {
            saveToneWarmthState(!!TONE_WARMTH_STATE.enabled, mode);
        }

        function fillWarmthPrompt(text) {
            var input = document.getElementById('tw-ab-message');
            if (input) {
                input.value = text;
                input.focus();
            }
        }

        function selectWarmthSample(idx) {
            var sample = TONE_WARMTH_SAMPLES[idx];
            if (!sample) return;
            document.querySelectorAll('[data-tw-sample-idx]').forEach(function (btn) {
                var active = Number(btn.getAttribute('data-tw-sample-idx')) === idx;
                btn.classList.toggle('is-active', active);
            });
            var u = document.getElementById('tw-sample-user-text');
            var c = document.getElementById('tw-sample-cold');
            var w = document.getElementById('tw-sample-warm');
            var g = document.getElementById('tw-sample-gpt');
            var tags = document.getElementById('tw-sample-tags');
            if (u) u.textContent = sample.user || '';
            if (c) c.textContent = sample.cold || '';
            if (w) w.textContent = sample.warm || '';
            if (g) g.textContent = sample.gpt_bad || '';
            if (tags) {
                tags.innerHTML = (sample.tags || []).map(function (t) {
                    return '<span class="warmth-tag">' + ragEsc(t) + '</span>';
                }).join('');
            }
        }

        function formatWarmthText(raw) {
            var esc = ragEsc(String(raw || ''));
            return esc.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
        }

        function renderWarmthMetrics(v) {
            if (!v || !v.ok) {
                return '<span style="color:var(--err-fg);">Lỗi: ' + ragEsc((v && v.error) || 'Upstream error') + '</span>';
            }
            var parts = [];
            parts.push('<span>In: <strong>' + Number(v.prompt_tokens || 0).toLocaleString('vi-VN') + '</strong></span>');
            if (Number(v.cached_tokens || 0) > 0) {
                parts.push('<span style="color:#15803d;">Cached: <strong>' + Number(v.cached_tokens).toLocaleString('vi-VN') + '</strong></span>');
            }
            parts.push('<span>Out: <strong>' + Number(v.completion_tokens || 0).toLocaleString('vi-VN') + '</strong></span>');
            if (v.is_luna) {
                parts.push('<span>Chi phí: <strong>~' + Number(v.cost_vnd || 0).toLocaleString('vi-VN', { maximumFractionDigits: 2 }) + 'đ</strong></span>');
            } else {
                parts.push('<span>Chi phí: <strong>0đ</strong></span>');
            }
            return parts.join('');
        }

        function runToneWarmthCompare() {
            var input = document.getElementById('tw-ab-message');
            var btn = document.getElementById('tw-ab-run-btn');
            var errBox = document.getElementById('tw-ab-error');
            var emptyBox = document.getElementById('tw-ab-empty');
            var loadBox = document.getElementById('tw-ab-loading');
            var resBox = document.getElementById('tw-ab-result');
            if (!input || !btn) return;

            var msg = String(input.value || '').trim();
            if (msg.length < 2) {
                if (errBox) { errBox.textContent = 'Vui lòng nhập câu hỏi (tối thiểu 2 ký tự).'; errBox.hidden = false; }
                return;
            }

            if (errBox) { errBox.hidden = true; errBox.textContent = ''; }
            if (emptyBox) emptyBox.hidden = true;
            if (resBox) resBox.hidden = true;
            if (loadBox) loadBox.hidden = false;

            btn.disabled = true;
            var prevTxt = btn.textContent;
            btn.textContent = 'Đang chạy 2 lượt AI thật...';

            var profileSel = document.getElementById('tw-ab-profile');
            var pronounSel = document.getElementById('tw-ab-pronoun');

            fetch(@json(route('admin.settings.tone_warmth.compare')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': @json(csrf_token())
                },
                body: JSON.stringify({
                    message: msg,
                    profile_id: profileSel && profileSel.value ? Number(profileSel.value) : null,
                    pronoun_override: pronounSel ? pronounSel.value : 'keep',
                    mode: TONE_WARMTH_STATE.mode || 'balanced'
                })
            })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
            .then(function (res) {
                if (loadBox) loadBox.hidden = true;
                if (!res.data || (!res.data.off && !res.data.on)) {
                    if (errBox) {
                        errBox.textContent = (res.data && res.data.message) ? res.data.message : 'Không thể chạy so sánh A/B lúc này.';
                        errBox.hidden = false;
                    }
                    if (emptyBox) emptyBox.hidden = false;
                    return;
                }

                var d = res.data;
                var off = d.off || {};
                var on = d.on || {};

                document.getElementById('tw-off-meta').textContent = (off.key_name || '—') + ' · ' + Number(off.duration_ms || 0) + ' ms';
                document.getElementById('tw-off-reply').innerHTML = off.ok ? formatWarmthText(off.reply) : ('<span style="color:var(--err-fg);">' + ragEsc(off.error || 'Lỗi') + '</span>');
                document.getElementById('tw-off-metrics').innerHTML = renderWarmthMetrics(off);

                document.getElementById('tw-on-meta').textContent = (on.key_name || '—') + ' · ' + Number(on.duration_ms || 0) + ' ms';
                document.getElementById('tw-on-reply').innerHTML = on.ok ? formatWarmthText(on.reply) : ('<span style="color:var(--err-fg);">' + ragEsc(on.error || 'Lỗi') + '</span>');
                document.getElementById('tw-on-metrics').innerHTML = renderWarmthMetrics(on);

                var chBox = document.getElementById('tw-on-changes');
                var changes = Array.isArray(on.f7b_changes) ? on.f7b_changes : [];
                if (changes.length) {
                    chBox.innerHTML = changes.map(function (c) {
                        return '<span class="warmth-tag">✓ F7b: ' + ragEsc(c) + '</span>';
                    }).join('');
                } else if (on.ok) {
                    chBox.innerHTML = '<span class="warmth-tag">✓ F6 Prompt đã viết mềm tự nhiên (0 lỗi F7b)</span>';
                } else {
                    chBox.innerHTML = '';
                }

                var totTok = Number(off.total_tokens || 0) + Number(on.total_tokens || 0);
                var totVnd = Number(off.cost_vnd || 0) + Number(on.cost_vnd || 0);
                var sumEl = document.getElementById('tw-ab-summary');
                if (sumEl) {
                    sumEl.innerHTML = '<span>Hồ sơ: <strong>' + ragEsc(d.profile_name || '') + '</strong> · Xưng hô: <strong>' + ragEsc(d.pronoun_used || '') + '</strong></span>'
                        + '<span>Tổng A/B thực: <strong>' + totTok.toLocaleString('vi-VN') + ' tok</strong> · <strong>~' + totVnd.toLocaleString('vi-VN', { maximumFractionDigits: 2 }) + 'đ</strong></span>';
                }

                if (d.pool_usage && typeof updatePoolQuotaWidgets === 'function') {
                    updatePoolQuotaWidgets(d.pool_usage);
                }
                if (resBox) resBox.hidden = false;
            })
            .catch(function () {
                if (loadBox) loadBox.hidden = true;
                if (errBox) { errBox.textContent = 'Lỗi kết nối khi chạy so sánh A/B.'; errBox.hidden = false; }
                if (emptyBox) emptyBox.hidden = false;
            })
            .finally(function () {
                btn.disabled = false;
                btn.textContent = prevTxt;
            });
        }
