        var modal = document.getElementById('widget-modal');
        var logModal = document.getElementById('log-detail-modal');
        var form = document.getElementById('widget-form');

        var TAB_META = {
            pool: {
                title: 'AI Key Pool',
                desc: 'Xoay vòng tự động Cloudflare Workers AI & Groq từ file .env, theo dõi hạn mức theo ngày (UTC).'
            },
            logs: {
                title: 'Nhật ký Request',
                desc: 'Tra cứu hội thoại hỏi → đáp, tokens, Neurons và tốc độ xử lý theo giờ Việt Nam (GMT+7).'
            },
            widgets: {
                title: 'CDN Chat Widgets',
                desc: 'Cấp mã nhúng script cho từng website, khóa theo domain và đặt giới hạn câu hỏi mỗi ngày.'
            },
            tokens: {
                title: 'Server API Tokens',
                desc: 'Tạo Bearer Token chuẩn OpenAI để kết nối Satek CRM hoặc backend nội bộ vào Gateway.'
            },
            simulator: {
                title: 'FE Config Simulator',
                desc: 'Giả lập đầy đủ cấu hình BotConfig của Satek-Client-FE và test trực tiếp trên Pipeline thực tế (không lộ FE).'
            },
            rules: {
                title: 'Quy chuẩn & Lưu trữ (F0 → F8)',
                desc: 'Minh bạch toàn bộ ngưỡng chống spam, danh sách Guardrail an ninh, định tuyến AI và bản đồ lưu trữ DB/Cache đọc trực tiếp từ code.'
            },
            rag: {
                title: 'Test RAG PHP',
                desc: 'Chọn kho kiến thức, nhập câu hỏi khách hàng và xem ngay các đoạn tài liệu PHP RAG trích ra (0đ).'
            }
        };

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
                if (tab === 'simulator' || tab === 'rules' || tab === 'rag') kpiStrip.setAttribute('hidden', '');
                else kpiStrip.removeAttribute('hidden');
            }
            if (primaryCta) {
                if (tab === 'simulator' || tab === 'rules' || tab === 'rag') primaryCta.setAttribute('hidden', '');
                else primaryCta.removeAttribute('hidden');
            }

            if (updateUrl !== false && window.history && window.history.replaceState) {
                var url = new URL(window.location.href);
                url.searchParams.set('tab', tab);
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

        function openLogModal(log) {
            document.getElementById('log-modal-title').textContent = 'Request #' + log.id + ' · ' + log.source;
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

            // Tab Sơ đồ F0 -> F8: dùng pipeline_trace thật nếu có, hoặc tự dựng lại sạch từ log cũ
            renderLogFlowTab(log, lastUserText);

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
                var sqLunaUsd = document.getElementById('sq-luna-usd');
                if (sqLunaUsd) sqLunaUsd.textContent = '($' + lunaUsdStr + ')';
                var sqLunaPct = document.getElementById('sq-luna-pct');
                if (sqLunaPct) sqLunaPct.textContent = lunaPct + '%';
                var sqLunaBar = document.getElementById('sq-luna-bar');
                if (sqLunaBar) { sqLunaBar.style.width = lunaClamped + '%'; sqLunaBar.className = lunaBarClass; }
                var sqLunaRemain = document.getElementById('sq-luna-remain');
                if (sqLunaRemain) sqLunaRemain.textContent = 'Còn ~' + fmtVnd(lunaRemainVnd) + ' / ' + fmtVnd(lunaBudgetVnd) + ' ($' + lunaBudgetUsd + ')';
                var sqLunaTok = document.getElementById('sq-luna-tok');
                if (sqLunaTok) {
                    var reqLabel = Number(usage.luna_used || 0).toLocaleString('en-US') + ' lượt · ' + Number(usage.luna_tokens_used || 0).toLocaleString('en-US') + ' tok';
                    var perReqLabel = lunaVndPerReq > 0 ? ('~' + fmtVnd(lunaVndPerReq) + '/lượt') : '0đ';
                    sqLunaTok.innerHTML = '<span>' + reqLabel + '</span><span>' + perReqLabel + '</span>';
                }
            }

            var kpiPct = document.getElementById('kpi-pool-pct');
            var kpiBar = document.getElementById('kpi-pool-bar');
            var kpiSub = document.getElementById('kpi-pool-sub');
            var mobilePill = document.getElementById('mobile-pool-pill');

            if (hasLuna && isProd) {
                var lunaBarW = lunaPct > 0 ? Math.max(1.5, Math.min(100, lunaPct)) : 0;
                if (kpiPct) kpiPct.innerHTML = '~' + fmtVnd(lunaCostVnd) + ' <span class="kpi-unit">(' + lunaPct + '%)</span>';
                if (kpiBar) { kpiBar.style.width = lunaBarW + '%'; kpiBar.className = 'prog-fill' + (lunaPct >= 100 ? ' is-full' : (lunaPct >= 75 ? ' is-warn' : '')); }
                if (kpiSub) kpiSub.textContent = 'Còn ~' + fmtVnd(lunaRemainVnd) + ' · Free: CF ' + cfPct + '% · Groq ' + groqPct + '%';
                if (mobilePill) mobilePill.textContent = 'Luna ~' + fmtVnd(lunaCostVnd);
            } else {
                if (kpiPct) kpiPct.textContent = freePct + '%';
                if (kpiBar) { kpiBar.style.width = clampedFree + '%'; kpiBar.className = freeBarClass; }
                var parts = [];
                if (Number(usage.cloudflare_keys || 0) > 0) parts.push('CF ' + cfPct + '%');
                if (Number(usage.groq_keys || 0) > 0) parts.push('Groq ' + groqPct + '%');
                if (hasLuna) parts.push('Luna ~' + fmtVnd(lunaCostVnd));
                if (kpiSub && parts.length > 0) kpiSub.textContent = parts.join(' · ');
                if (mobilePill) mobilePill.textContent = 'Pool ' + freePct + '%';
            }
        }

        // === Tab: Quy chuẩn & Lưu trữ — 3 Sub-Tabs + 0ms Live Rule Tester ===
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

        function ragHighlightText(text, query) {
            var escaped = ragEsc(text);
            var q = String(query || '').trim();
            if (!q) return escaped;
            var stop = { cho:1, hoi:1, minh:1, ben:1, ban:1, shop:1, nao:1, sao:1, the:1, nay:1, kia:1, bao:1, nhieu:1, co:1, khong:1, la:1, cua:1, va:1, voi:1, cac:1, goi:1, loai:1, mot:1, hay:1, duoc:1, toi:1, em:1, anh:1, chi:1 };
            var words = q.split(/[\s,.;:?!()\/\\\-]+/).filter(function (w) {
                var low = w.toLowerCase();
                return w.length >= 2 && !stop[low];
            });
            if (!words.length) return escaped;
            // Deduplicate & sort longest first so multi-char matches wrap cleanly
            var uniq = Array.from(new Set(words)).sort(function (a, b) { return b.length - a.length; }).slice(0, 8);
            var pattern = uniq.map(function (w) { return w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }).join('|');
            try {
                var re = new RegExp('(' + pattern + ')', 'gi');
                return escaped.replace(re, '<mark class="rag-hl">$1</mark>');
            } catch (e) {
                return escaped;
            }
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
                var picked = Array.isArray(d.picked_chunks) ? d.picked_chunks : [];
                var runners = Array.isArray(d.runner_up_chunks) ? d.runner_up_chunks : [];
                var qnas = Array.isArray(d.picked_qna) ? d.picked_qna : [];
                var status = rt.status || 'in_scope';

                ragLastTestedQuestion = question;
                ragLastTopSnippet = picked.length ? String(picked[0].clean_content || picked[0].content || '').slice(0, 140) : '';

                // 1. Verdict Banner (real F1 / F2 / Out-of-Scope Lite / In-Scope)
                var banner = document.getElementById('rag-verdict-banner');
                var pill = document.getElementById('rag-verdict-pill');
                var headlineEl = document.getElementById('rag-summary-headline');
                var subEl = document.getElementById('rag-summary-sub');
                var llmEl = document.getElementById('rag-verdict-llm');
                var followBtn = document.getElementById('rag-followup-btn');

                var bannerCls = 'is-in-scope';
                var pillCls = 'pill-cf';
                if (status === 'fast_path') { bannerCls = 'is-fast'; pillCls = 'pill-ok'; }
                else if (status === 'out_of_scope') { bannerCls = 'is-oos'; pillCls = 'pill-warn'; }
                else if (status === 'blocked') { bannerCls = 'is-blocked'; pillCls = 'pill-err'; }

                banner.className = 'card rag-verdict-banner ' + bannerCls;
                pill.className = 'pill ' + pillCls;
                pill.textContent = rt.stage || 'F5 → F6a';
                headlineEl.textContent = rt.title || '';
                subEl.textContent = (rt.subtitle || '') + (d.source_label ? (' · ' + d.source_label) : '');
                llmEl.textContent = rt.llm_target || '';
                if (followBtn) followBtn.hidden = (status !== 'in_scope');

                // 2. Toggle 3 truthful result layouts
                var scCard = document.getElementById('rag-shortcircuit-card');
                var oosCard = document.getElementById('rag-oos-card');
                var inScopeGrid = document.getElementById('rag-inscope-grid');
                var devCard = document.getElementById('rag-dev-card');

                scCard.hidden = true;
                oosCard.hidden = true;
                inScopeGrid.hidden = true;

                if (status === 'fast_path' || status === 'blocked') {
                    document.getElementById('rag-shortcircuit-reply').textContent = rt.bot_reply || '(Trả lời mẫu 0đ)';
                    scCard.hidden = false;
                    devCard.hidden = true;
                } else if (status === 'out_of_scope') {
                    document.getElementById('rag-oos-catalog').textContent = rt.catalog_preview || '(Kho chưa có mục lục)';
                    oosCard.hidden = false;
                    devCard.hidden = false;
                } else {
                    inScopeGrid.hidden = false;
                    devCard.hidden = false;
                    document.getElementById('rag-docs-col-label').textContent = 'Tài liệu bot sẽ đọc (' + picked.length + ' đoạn)';
                    document.getElementById('rag-qna-col-label').textContent = 'Hỏi – Đáp Q&A khớp (' + qnas.length + ' câu)';

                    // Render Clean Humanized Document Cards (NO UUID, Sans-Serif, Highlighted, 3-line clamp + expand)
                    var pickedEl = document.getElementById('rag-picked-list');
                    if (!picked.length) {
                        pickedEl.innerHTML = '<div class="card rag-doc-card"><strong class="rag-doc-title">Chưa có tài liệu</strong><div class="rag-doc-body">Hồ sơ đang chọn chưa bật tệp kiến thức nào.</div></div>';
                    } else {
                        pickedEl.innerHTML = picked.map(function (c) {
                            var isTop = c.rank === 1;
                            var badgeCls = c.match_tone === 'ok' ? 'pill-ok' : 'pill-neutral';
                            var bodyText = c.clean_content || c.content || '';
                            var isLong = bodyText.length > 220 || (bodyText.match(/\n/g) || []).length >= 3;
                            return '<article class="card rag-doc-card' + (isTop ? ' is-top' : '') + '">'
                                + '<div class="rag-doc-head">'
                                +   '<div class="rag-doc-title-row">'
                                +     '<span class="rag-rank-badge num' + (isTop ? '' : ' is-muted') + '">' + c.rank + '</span>'
                                +     '<h3 class="rag-doc-title">' + ragHighlightText(c.display_title || c.title || c.source, question) + '</h3>'
                                +   '</div>'
                                +   '<span class="pill ' + badgeCls + '" style="font-size:11px;flex-shrink:0;">' + ragEsc(c.match_label || 'Liên quan') + '</span>'
                                + '</div>'
                                + '<div class="rag-doc-body' + (isLong ? ' is-clamped' : '') + '">' + ragHighlightText(bodyText, question) + '</div>'
                                + '<div class="rag-doc-foot">'
                                +   (isLong ? '<button type="button" class="rag-expand-btn" onclick="ragToggleDocBody(this)">Xem đầy đủ ▾</button>' : '<span></span>')
                                +   '<span class="f-hint num">' + c.chars + ' ký tự</span>'
                                + '</div>'
                                + '</article>';
                        }).join('');
                    }

                    // Render Matched Q&A Cards in Right Column
                    var qnaList = document.getElementById('rag-qna-list');
                    if (!qnas.length) {
                        qnaList.innerHTML = '<div class="card rag-doc-card"><div class="rag-doc-body" style="color:var(--grey-500);">Không có câu Q&amp;A nào khớp trực tiếp — AI sẽ trả lời dựa trên các đoạn tài liệu bên trái.</div></div>';
                    } else {
                        qnaList.innerHTML = qnas.map(function (qa) {
                            var ans = qa.answer || '';
                            var isLongQ = ans.length > 210;
                            return '<article class="card rag-doc-card">'
                                + '<h3 class="rag-doc-title">' + ragHighlightText(qa.question || '', question) + '</h3>'
                                + '<div class="rag-doc-body' + (isLongQ ? ' is-clamped' : '') + '">' + ragHighlightText(ans, question) + '</div>'
                                + (isLongQ ? '<div class="rag-doc-foot"><button type="button" class="rag-expand-btn" onclick="ragToggleDocBody(this)">Xem đầy đủ ▾</button><span></span></div>' : '')
                                + '</article>';
                        }).join('');
                    }
                }

                // 3. Render Dev X-Ray inside collapsed <details>
                var xrHtml = '';
                xrHtml += '<div class="rag-xray-cell full"><span class="rag-xray-label">Câu truy vấn gửi BM25</span><div class="rag-xray-val">' + ragEsc(xr.retrieval_query || '') + '</div></div>';
                if (xr.focused_clause) {
                    xrHtml += '<div class="rag-xray-cell full"><span class="rag-xray-label">Câu trọng tâm tách từ tin dài</span><div class="rag-xray-val">' + ragEsc(xr.focused_clause) + '</div></div>';
                }
                if (picked.length) {
                    xrHtml += '<div class="rag-xray-cell full"><span class="rag-xray-label">Tên file gốc &amp; điểm BM25 các đoạn đã chọn</span><div class="rag-xray-val mono" style="font-size:12px;">'
                        + picked.map(function (c) { return '#' + c.rank + ' ' + ragEsc(c.source) + ' · BM25=' + c.bm25_score; }).join('<br>')
                        + '</div></div>';
                }
                var renderPills = function (arr, cls, emptyText) {
                    if (!arr || !arr.length) return '<span class="f-hint">' + emptyText + '</span>';
                    return '<div class="rag-pill-row">' + arr.map(function (t) {
                        return '<span class="pill ' + cls + ' mono" style="font-size:11.5px;">' + ragEsc(t) + '</span>';
                    }).join('') + '</div>';
                };
                xrHtml += '<div class="rag-xray-cell"><span class="rag-xray-label">Mã SKU &amp; Title Owner</span>' + renderPills((xr.matched_skus || []).concat(xr.title_owners || []), 'pill-cf', 'Không có') + '</div>';
                xrHtml += '<div class="rag-xray-cell"><span class="rag-xray-label">Từ khóa hiếm (IDF)</span>' + renderPills(xr.rare_terms, 'pill-neutral', 'Không có') + '</div>';
                document.getElementById('rag-xray-details').innerHTML = xrHtml;

                // Render Runner-Ups inside collapsed <details>
                var ruCard = document.getElementById('rag-runnerup-card');
                var ruTbody = document.getElementById('rag-runnerup-tbody');
                if (runners.length) {
                    ruTbody.innerHTML = runners.map(function (r) {
                        return '<tr>'
                            + '<td><strong style="display:block;font-size:13px;color:var(--grey-900);">' + ragEsc(r.display_title || r.title) + '</strong><span class="mono f-hint">' + ragEsc(r.source) + '</span></td>'
                            + '<td style="font-size:12.5px;color:var(--grey-700);">' + ragEsc(r.preview) + '…</td>'
                            + '<td class="num" style="text-align:right;font-weight:700;">' + r.bm25_score + '</td>'
                            + '</tr>';
                    }).join('');
                    ruCard.hidden = false;
                } else {
                    ruCard.hidden = true;
                }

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
