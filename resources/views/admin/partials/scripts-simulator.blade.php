        /* ========== FE Config Simulator (DB Profiles + KB Upload + Multi-Turn Sandbox) ========== */
        var simProfiles = Array.isArray(window.__SIM_PROFILES__) ? window.__SIM_PROFILES__ : [];
        var simCurrentProfile = null;
        var simKbFiles = [];
        var simQnaItems = [];
        var simEditingKbId = null;
        var simHistory = [];
        var simRollingSummary = '';
        var simLeadName = '';
        var simLeadPhone = '';
        var simLastSystemPrompt = '';
        var simBusy = false;
        var simDirty = false;

        function simFormatBytes(bytes) {
            var n = Number(bytes || 0);
            return n >= 1024 ? (n / 1024).toFixed(1) + ' KB' : (n + ' B');
        }

        function simSetSaveState(state, label) {
            var badge = document.getElementById('sim-save-badge');
            if (!badge) return;
            simDirty = state === 'dirty';
            badge.className = 'pill ' + (state === 'saved' ? 'pill-ok' : (state === 'error' ? 'pill-err' : 'pill-warn'));
            badge.textContent = label || (state === 'saved' ? '✓ Đã lưu' : '● Chưa lưu');
        }

        function simMarkDirty() {
            var roleVal = document.getElementById('sim-role').value.trim();
            document.getElementById('sim-chat-title').textContent = roleVal || 'Trợ lý AI';
            simSetSaveState('dirty', '● Chưa lưu');
        }

        function simOpenProfile(id, updateUrl) {
            var found = simProfiles.find(function (p) { return Number(p.id) === Number(id); });
            if (!found) return;
            simCurrentProfile = found;
            simKbFiles = (found.kbFiles || []).map(function (f) { return Object.assign({}, f); });
            simQnaItems = (found.qnaItems || []).map(function (q) { return Object.assign({}, q); });
            simEditingKbId = null;

            document.getElementById('sim-profile-name').value = found.name || '';
            document.getElementById('sim-role').value = found.role || '';
            document.getElementById('sim-pronoun').value = found.pronoun || 'Em/ Anh-Chị (Thân mật, CSKH)';
            document.getElementById('sim-tone').value = found.tone || 'friendly';
            document.getElementById('sim-length').value = String(found.responseLength || '4');
            document.getElementById('sim-temp').value = String(found.temperature ?? 0.4);
            document.getElementById('sim-temp-val').textContent = String(found.temperature ?? 0.4);
            document.getElementById('sim-effort').value = found.reasoningEffort || 'low';
            document.getElementById('sim-fallback').value = found.fallbackAction || 'staff';
            document.getElementById('sim-guidance').value = found.businessGuidance || '';
            document.getElementById('sim-use-kb').checked = found.useKnowledge !== false;
            document.getElementById('sim-use-qa').checked = found.useQa !== false;
            document.getElementById('sim-satek-schema').checked = found.simulateSatekSchema !== false;
            document.getElementById('sim-known-name').value = found.knownName || '';
            document.getElementById('sim-known-phone').value = found.knownPhone || '';
            document.getElementById('sim-chat-title').textContent = found.role || found.name || 'Trợ lý AI';

            document.getElementById('sim-list-view').setAttribute('hidden', '');
            document.getElementById('sim-editor-view').removeAttribute('hidden');
            document.getElementById('sim-kb-editor').setAttribute('hidden', '');

            simSwitchSubtab('behavior');
            simRenderKbList();
            simRenderQnaList();
            simResetChat();
            simSetSaveState('saved', '✓ Đã lưu');
            simHideImportBanner();

            if (updateUrl !== false && window.history && window.history.replaceState) {
                var url = new URL(window.location.href);
                url.searchParams.set('tab', 'simulator');
                url.searchParams.set('profile', String(found.id));
                window.history.replaceState({}, '', url.toString());
            }
        }

        function simBackToList() {
            if (simDirty && !confirm('Bạn có thay đổi chưa lưu vào DB. Vẫn quay lại danh sách?')) {
                return;
            }
            simCurrentProfile = null;
            document.getElementById('sim-editor-view').setAttribute('hidden', '');
            document.getElementById('sim-list-view').removeAttribute('hidden');
            if (window.history && window.history.replaceState) {
                var url = new URL(window.location.href);
                url.searchParams.set('tab', 'simulator');
                url.searchParams.delete('profile');
                window.history.replaceState({}, '', url.toString());
            }
        }

        function simSwitchSubtab(name) {
            document.querySelectorAll('[data-sim-subtab]').forEach(function (b) {
                b.setAttribute('aria-pressed', b.getAttribute('data-sim-subtab') === name ? 'true' : 'false');
            });
            document.querySelectorAll('[data-sim-panel]').forEach(function (p) {
                if (p.getAttribute('data-sim-panel') === name) p.removeAttribute('hidden');
                else p.setAttribute('hidden', '');
            });
        }

        function simReadConfig() {
            return {
                name: document.getElementById('sim-profile-name').value.trim() || 'Cấu hình FE',
                role: document.getElementById('sim-role').value.trim() || 'Trợ lý AI',
                pronoun: document.getElementById('sim-pronoun').value,
                tone: document.getElementById('sim-tone').value,
                responseLength: document.getElementById('sim-length').value,
                temperature: parseFloat(document.getElementById('sim-temp').value || '0.4'),
                reasoningEffort: document.getElementById('sim-effort').value,
                fallbackAction: document.getElementById('sim-fallback').value,
                businessGuidance: document.getElementById('sim-guidance').value,
                useKnowledge: document.getElementById('sim-use-kb').checked,
                useQa: document.getElementById('sim-use-qa').checked,
                simulateSatekSchema: document.getElementById('sim-satek-schema').checked,
                knownName: document.getElementById('sim-known-name').value.trim(),
                knownPhone: document.getElementById('sim-known-phone').value.trim(),
                kbFiles: simKbFiles,
                qnaItems: simQnaItems
            };
        }

        function simRenderKbList() {
            document.getElementById('sim-kb-count').textContent = String(simKbFiles.length);
            var dlBtn = document.getElementById('sim-kb-download-btn');
            if (dlBtn) dlBtn.disabled = simKbFiles.length === 0;
            var wrap = document.getElementById('sim-kb-list');
            wrap.innerHTML = '';
            if (simKbFiles.length === 0) {
                wrap.innerHTML = '<div class="f-hint" style="text-align:center;padding:18px 8px">Chưa có file tài liệu nào. Bấm <strong>↑ Tải lên / .zip</strong> hoặc kéo thả file từ FE vào khung trên.</div>';
                return;
            }
            simKbFiles.forEach(function (f) {
                var row = document.createElement('div');
                row.className = 'sim-file-row';

                var meta = document.createElement('div');
                meta.className = 'sim-file-meta';

                var cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.checked = f.enabled !== false;
                cb.title = 'Bật/tắt file này khi gửi AI';
                cb.onchange = function () {
                    f.enabled = cb.checked;
                    simMarkDirty();
                };

                var info = document.createElement('div');
                info.style.minWidth = '0';
                var nm = document.createElement('div');
                nm.className = 'sim-file-name mono';
                nm.textContent = f.name;
                nm.title = f.name;
                var sz = document.createElement('div');
                sz.className = 'f-hint num';
                sz.textContent = simFormatBytes((f.content || '').length) + (f.enabled === false ? ' · Đang tắt' : '');
                info.appendChild(nm);
                info.appendChild(sz);

                meta.appendChild(cb);
                meta.appendChild(info);

                var acts = document.createElement('div');
                acts.className = 'row-actions';

                var editBtn = document.createElement('button');
                editBtn.type = 'button';
                editBtn.className = 'btn btn-secondary btn-sm';
                editBtn.textContent = 'Sửa';
                editBtn.onclick = function () { simEditKbFile(f.id); };

                var delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-danger-ghost btn-sm';
                delBtn.textContent = 'Xóa';
                delBtn.onclick = function () { simDeleteKbFile(f.id, f.name); };

                acts.appendChild(editBtn);
                acts.appendChild(delBtn);

                row.appendChild(meta);
                row.appendChild(acts);
                wrap.appendChild(row);
            });
        }

        function simStartNewKbFile() {
            simEditingKbId = null;
            document.getElementById('sim-kb-edit-name').value = 'tai_lieu_moi.txt';
            document.getElementById('sim-kb-edit-content').value = '';
            document.getElementById('sim-kb-editor').removeAttribute('hidden');
            document.getElementById('sim-kb-edit-name').focus();
        }

        function simEditKbFile(fileId) {
            var f = simKbFiles.find(function (item) { return item.id === fileId; });
            if (!f) return;
            simEditingKbId = f.id;
            document.getElementById('sim-kb-edit-name').value = f.name;
            document.getElementById('sim-kb-edit-content').value = f.content || '';
            document.getElementById('sim-kb-editor').removeAttribute('hidden');
            document.getElementById('sim-kb-edit-content').focus();
        }

        function simCloseKbEditor() {
            simEditingKbId = null;
            document.getElementById('sim-kb-editor').setAttribute('hidden', '');
        }

        async function simCommitKbFileEdit() {
            var name = document.getElementById('sim-kb-edit-name').value.trim();
            var content = document.getElementById('sim-kb-edit-content').value;
            if (!name) { alert('Vui lòng nhập tên file.'); return; }
            if (simEditingKbId) {
                var target = simKbFiles.find(function (item) { return item.id === simEditingKbId; });
                if (target) {
                    target.name = name;
                    target.content = content;
                    target.size = content.length;
                }
            } else {
                simKbFiles.push({
                    id: 'kb_' + Math.random().toString(36).slice(2, 10),
                    name: name,
                    content: content,
                    size: content.length,
                    enabled: true
                });
            }
            simCloseKbEditor();
            simRenderKbList();
            await simSaveToServer();
        }

        function simShowImportBanner(kind, text) {
            var banner = document.getElementById('sim-import-banner');
            var body = document.getElementById('sim-import-banner-text');
            if (!banner || !body) return;
            banner.className = 'sim-import-banner' + (kind === 'warn' ? ' is-warn' : (kind === 'err' ? ' is-err' : ''));
            body.textContent = text;
            banner.removeAttribute('hidden');
        }

        function simHideImportBanner() {
            var banner = document.getElementById('sim-import-banner');
            if (banner) banner.setAttribute('hidden', '');
        }

        function simDownloadExport(kind) {
            if (!simCurrentProfile) return;
            if (kind === 'kb' && simKbFiles.length === 0) {
                simShowImportBanner('warn', 'Chưa có tài liệu Kho kiến thức nào để tải (.zip).');
                return;
            }
            if (kind === 'qna' && simQnaItems.length === 0) {
                simShowImportBanner('warn', 'Chưa có câu hỏi Q&A nào để tải (.txt).');
                return;
            }
            var url = window.__SIM_ROUTES__.updateBase + '/' + simCurrentProfile.id + '/export/' + encodeURIComponent(kind);
            window.location.assign(url);
        }

        async function simImportFiles(fileList, target, btnEl, defaultLabel, inputEl) {
            if (!simCurrentProfile || !fileList || fileList.length === 0) return;
            var fd = new FormData();
            for (var i = 0; i < fileList.length; i++) {
                fd.append('files[]', fileList[i]);
            }
            fd.append('target', target || 'auto');
            fd.append('mode', 'merge');

            if (btnEl) {
                btnEl.disabled = true;
                btnEl.textContent = 'Đang nhập...';
            }

            try {
                var res = await fetch(window.__SIM_ROUTES__.updateBase + '/' + simCurrentProfile.id + '/import', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token())
                    },
                    body: fd
                });
                var data = await res.json();
                if (!res.ok || !data.ok) {
                    simShowImportBanner('err', data.message || 'Không thể nhập file đã chọn.');
                } else if (data.profile) {
                    simSyncProfileCache(data.profile);
                    simKbFiles = (data.profile.kbFiles || []).map(function (f) { return Object.assign({}, f); });
                    simQnaItems = (data.profile.qnaItems || []).map(function (q) { return Object.assign({}, q); });
                    simRenderKbList();
                    simRenderQnaList();
                    simSetSaveState('saved', '✓ Đã lưu DB');

                    var msg = data.summary || 'Đã nhập dữ liệu thành công.';
                    if (Array.isArray(data.warnings) && data.warnings.length > 0) {
                        msg += ' Lưu ý: ' + data.warnings.join(' ');
                        simShowImportBanner('warn', msg);
                    } else {
                        simShowImportBanner('ok', msg);
                    }

                    if (target === 'auto' && data.stats) {
                        var touchedDocs = (data.stats.added_docs || 0) + (data.stats.updated_docs || 0);
                        var touchedQas = (data.stats.added_qas || 0) + (data.stats.updated_qas || 0);
                        if (touchedDocs > 0 && touchedQas === 0) simSwitchSubtab('kb');
                        else if (touchedQas > 0 && touchedDocs === 0) simSwitchSubtab('qna');
                    }
                }
            } catch (err) {
                simShowImportBanner('err', 'Lỗi tải file lên: ' + (err && err.message ? err.message : String(err)));
            } finally {
                if (inputEl) inputEl.value = '';
                if (btnEl) {
                    btnEl.disabled = false;
                    btnEl.textContent = defaultLabel;
                }
            }
        }

        document.querySelectorAll('[data-sim-dropzone]').forEach(function (zone) {
            var target = zone.getAttribute('data-sim-dropzone') || 'auto';
            zone.addEventListener('dragover', function (e) {
                e.preventDefault();
                zone.classList.add('is-dragover');
            });
            zone.addEventListener('dragleave', function () {
                zone.classList.remove('is-dragover');
            });
            zone.addEventListener('drop', function (e) {
                e.preventDefault();
                zone.classList.remove('is-dragover');
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                    var btn = document.getElementById(target === 'qna' ? 'sim-qna-upload-btn' : 'sim-kb-upload-btn');
                    var label = target === 'qna' ? '↑ Tải file Q&A' : '↑ Tải lên / .zip';
                    simImportFiles(e.dataTransfer.files, target, btn, label, null);
                }
            });
        });

        async function simDeleteKbFile(fileId, fileName) {
            if (!simCurrentProfile || !confirm('Xóa file "' + fileName + '" khỏi Kho kiến thức?')) return;
            try {
                var res = await fetch(window.__SIM_ROUTES__.updateBase + '/' + simCurrentProfile.id + '/kb-files/' + encodeURIComponent(fileId), {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token())
                    }
                });
                var data = await res.json();
                if (res.ok && data.ok && data.profile) {
                    simSyncProfileCache(data.profile);
                    simKbFiles = (data.profile.kbFiles || []).map(function (f) { return Object.assign({}, f); });
                    simRenderKbList();
                    simSetSaveState('saved', '✓ Đã cập nhật KB');
                }
            } catch (err) {
                alert('Lỗi xóa file: ' + (err && err.message ? err.message : String(err)));
            }
        }

        function simRenderQnaList() {
            document.getElementById('sim-qna-count').textContent = String(simQnaItems.length);
            var dlBtn = document.getElementById('sim-qna-download-btn');
            if (dlBtn) dlBtn.disabled = simQnaItems.length === 0;
            var wrap = document.getElementById('sim-qna-list');
            wrap.innerHTML = '';
            if (simQnaItems.length === 0) {
                wrap.innerHTML = '<div class="f-hint" style="text-align:center;padding:18px 8px">Chưa có Q&amp;A nào. Bấm <strong>↑ Tải file Q&amp;A</strong> (từ Satek FE) hoặc <strong>+ Thêm Q&amp;A</strong>.</div>';
                return;
            }
            simQnaItems.forEach(function (item, idx) {
                var card = document.createElement('div');
                card.className = 'sim-qna-card';

                var head = document.createElement('div');
                head.style.display = 'flex';
                head.style.justifyContent = 'space-between';
                head.style.alignItems = 'center';
                var lbl = document.createElement('span');
                lbl.className = 'f-hint';
                lbl.style.fontWeight = '700';
                lbl.textContent = 'Q&A #' + (idx + 1);
                var del = document.createElement('button');
                del.type = 'button';
                del.className = 'btn btn-danger-ghost btn-sm';
                del.textContent = 'Xóa';
                del.onclick = function () {
                    simQnaItems.splice(idx, 1);
                    simRenderQnaList();
                    simMarkDirty();
                };
                head.appendChild(lbl);
                head.appendChild(del);

                var qInput = document.createElement('input');
                qInput.type = 'text';
                qInput.className = 'input-well sim-input-sm';
                qInput.placeholder = 'Câu hỏi khách thường hỏi...';
                qInput.value = item.question || '';
                qInput.oninput = function () { item.question = qInput.value; simMarkDirty(); };

                var aInput = document.createElement('textarea');
                aInput.className = 'input-well';
                aInput.style.minHeight = '58px';
                aInput.style.fontSize = '13px';
                aInput.placeholder = 'Câu trả lời mẫu...';
                aInput.value = item.answer || '';
                aInput.oninput = function () { item.answer = aInput.value; simMarkDirty(); };

                card.appendChild(head);
                card.appendChild(qInput);
                card.appendChild(aInput);
                wrap.appendChild(card);
            });
        }

        function simAddQnaItem() {
            simQnaItems.push({ question: '', answer: '' });
            simRenderQnaList();
            simMarkDirty();
        }

        function simSyncProfileCache(updated) {
            var idx = simProfiles.findIndex(function (p) { return Number(p.id) === Number(updated.id); });
            if (idx >= 0) simProfiles[idx] = updated;
            else simProfiles.unshift(updated);
            simCurrentProfile = updated;
        }

        async function simSaveToServer() {
            if (!simCurrentProfile) return;
            var btn = document.getElementById('sim-save-btn');
            var cfg = simReadConfig();
            btn.disabled = true;
            btn.textContent = 'Đang lưu...';

            try {
                var res = await fetch(window.__SIM_ROUTES__.updateBase + '/' + simCurrentProfile.id, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token())
                    },
                    body: JSON.stringify(cfg)
                });
                var data = await res.json();
                if (!res.ok || !data.ok) {
                    simSetSaveState('error', '✕ Lỗi lưu');
                    alert(data.message || 'Không thể lưu cấu hình.');
                } else {
                    simSyncProfileCache(data.profile);
                    simKbFiles = (data.profile.kbFiles || []).map(function (f) { return Object.assign({}, f); });
                    simQnaItems = (data.profile.qnaItems || []).map(function (q) { return Object.assign({}, q); });
                    simRenderKbList();
                    simRenderQnaList();
                    simSetSaveState('saved', '✓ Đã lưu DB');
                }
            } catch (err) {
                simSetSaveState('error', '✕ Lỗi mạng');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Lưu cấu hình';
            }
        }

        function simCopyConfigJson(btn) {
            var cfg = simReadConfig();
            var feJson = {
                role: cfg.role,
                pronoun: cfg.pronoun,
                temperature: cfg.temperature,
                tone: cfg.tone,
                responseLength: cfg.responseLength,
                businessGuidance: cfg.businessGuidance,
                useKnowledge: cfg.useKnowledge,
                useQa: cfg.useQa,
                fallbackAction: cfg.fallbackAction
            };
            copyText(JSON.stringify(feJson, null, 2), btn);
        }

        function simTogglePromptPreview() {
            var el = document.getElementById('sim-prompt-preview');
            if (!el.hasAttribute('hidden')) {
                el.setAttribute('hidden', '');
                return;
            }
            el.textContent = simLastSystemPrompt || 'Gửi 1 tin nhắn để xem chính xác System Prompt được ghép từ cấu hình FE & các file KB.';
            el.removeAttribute('hidden');
        }

        function simUpdateMemoryBar() {
            var bar = document.getElementById('sim-memory-bar');
            if (!bar) return;
            var windowCount = Math.min(simHistory.length, 10);
            var hasAnything = simHistory.length > 0 || simRollingSummary !== '' || simLeadName !== '' || simLeadPhone !== '';
            if (!hasAnything) {
                bar.setAttribute('hidden', '');
                return;
            }
            bar.removeAttribute('hidden');
            document.getElementById('sim-mem-window').textContent = 'History gửi AI: ' + windowCount + '/10 tin (tổng ' + simHistory.length + ')';

            var leadEl = document.getElementById('sim-mem-lead');
            var leadParts = [simLeadName, simLeadPhone].filter(Boolean);
            if (leadParts.length > 0) {
                leadEl.textContent = 'Lead: ' + leadParts.join(' · ');
                leadEl.removeAttribute('hidden');
            } else {
                leadEl.setAttribute('hidden', '');
            }

            document.getElementById('sim-mem-summary').textContent = simRollingSummary
                ? ('Summary dài hạn: ' + simRollingSummary)
                : 'Summary dài hạn: (chưa cập nhật)';
        }

        function simEscHtml(s) {
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function simResetChat() {
            simHistory = [];
            simRollingSummary = '';
            simLeadName = '';
            simLeadPhone = '';
            simUpdateMemoryBar();
            simFlowReset();
            var box = document.getElementById('sim-messages');
            box.innerHTML = '<div class="sim-empty-chat">Chọn câu mẫu phía trên hoặc gõ tin nhắn bên dưới để test trực tiếp Pipeline thật với Kho kiến thức &amp; cấu hình FE bên trái.</div>';
        }

        function simRenderMarkdownSafe(raw) {
            var esc = String(raw || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');

            var lines = esc.split(/\r?\n/);
            var html = [];
            var inList = false;

            function inlineFmt(str) {
                return str
                    .replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>')
                    .replace(/\*([^*\n]+)\*/g, '<em>$1</em>')
                    .replace(/&lt;(https?:\/\/[^&\s]+)&gt;/g, '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>')
                    .replace(/(^|[\s(>])(https?:\/\/[^\s&lt;&gt;&quot;)\]]+)/g, '$1<a href="$2" target="_blank" rel="noopener noreferrer">$2</a>');
            }

            for (var i = 0; i < lines.length; i++) {
                var line = lines[i].trim();
                if (!line) {
                    if (inList) { html.push('</ul>'); inList = false; }
                    continue;
                }
                if (/^(?:-|•|\*)\s+/.test(line)) {
                    if (!inList) { html.push('<ul>'); inList = true; }
                    html.push('<li>' + inlineFmt(line.replace(/^(?:-|•|\*)\s+/, '')) + '</li>');
                } else {
                    if (inList) { html.push('</ul>'); inList = false; }
                    html.push('<p>' + inlineFmt(line) + '</p>');
                }
            }
            if (inList) html.push('</ul>');
            return html.join('');
        }

        function simAppendBubble(role, text, meta) {
            var box = document.getElementById('sim-messages');
            var empty = box.querySelector('.sim-empty-chat');
            if (empty) empty.remove();

            var wrap = document.createElement('div');
            wrap.className = 'sim-bubble-wrap ' + (role === 'user' ? 'is-user' : (role === 'error' ? 'is-bot is-err' : 'is-bot'));

            var bubble = document.createElement('div');
            if (role === 'bot' && text !== 'Đang chạy qua Gateway Pipeline...') {
                bubble.className = 'sim-bubble';
                bubble.innerHTML = simRenderMarkdownSafe(text);
            } else {
                bubble.className = 'sim-bubble is-raw';
                bubble.textContent = text;
            }
            wrap.appendChild(bubble);

            if (meta) {
                var metaRow = document.createElement('div');
                metaRow.className = 'sim-meta num';

                if (meta._styleTag) {
                    var st = document.createElement('span');
                    st.className = 'pill pill-neutral';
                    st.style.fontSize = '11px';
                    st.textContent = meta._styleTag;
                    metaRow.appendChild(st);
                }

                if (meta.key_name) {
                    var k = document.createElement('span');
                    var isZero = /^(shield:|cache:|router:)/.test(meta.key_name);
                    k.className = 'pill ' + (isZero ? 'pill-ok' : 'pill-cf');
                    k.style.fontSize = '11px';
                    k.textContent = meta.key_name;
                    metaRow.appendChild(k);
                }
                if (meta.duration_ms) {
                    var d = document.createElement('span');
                    d.textContent = meta.duration_ms + ' ms';
                    metaRow.appendChild(d);
                }
                if (meta.usage && meta.usage.total_tokens) {
                    var t = document.createElement('span');
                    t.textContent = '· ' + Number(meta.usage.total_tokens).toLocaleString() + ' tok';
                    metaRow.appendChild(t);
                }
                if (meta.parsed && (meta.parsed.name || meta.parsed.phone)) {
                    var lead = document.createElement('span');
                    lead.className = 'pill pill-warn';
                    lead.style.fontSize = '11px';
                    lead.textContent = 'Lead: ' + [meta.parsed.name, meta.parsed.phone].filter(Boolean).join(' · ');
                    metaRow.appendChild(lead);
                }
                if (typeof meta._traceRunIdx === 'number' && meta._traceRunIdx >= 0) {
                    var traceBtn = document.createElement('button');
                    traceBtn.type = 'button';
                    traceBtn.className = 'sim-trace-link-btn';
                    traceBtn.textContent = 'Xem sơ đồ F0 → F8';
                    traceBtn.onclick = (function (idx) {
                        return function () { simFlowRenderRun(idx, true); };
                    })(meta._traceRunIdx);
                    metaRow.appendChild(traceBtn);
                }
                wrap.appendChild(metaRow);

                if (meta.parsed) {
                    var det = document.createElement('details');
                    det.style.fontSize = '11px';
                    det.style.color = 'var(--grey-500)';
                    var sum = document.createElement('summary');
                    sum.style.cursor = 'pointer';
                    sum.textContent = 'Xem JSON Satek';
                    var pre = document.createElement('pre');
                    pre.className = 'mono';
                    pre.style.margin = '4px 0 0';
                    pre.style.padding = '8px';
                    pre.style.borderRadius = '8px';
                    pre.style.background = 'var(--surface)';
                    pre.style.whiteSpace = 'pre-wrap';
                    pre.textContent = JSON.stringify(meta.parsed, null, 2);
                    det.appendChild(sum);
                    det.appendChild(pre);
                    wrap.appendChild(det);
                }
            }

            box.appendChild(wrap);
            box.scrollTop = box.scrollHeight;
            return wrap;
        }

        function simQuickSend(text) {
            document.getElementById('sim-input').value = text;
            simSendMessage();
        }

        function simHandleSubmit(e) {
            e.preventDefault();
            simSendMessage();
        }

        async function simSendMessage() {
            if (simBusy) return;
            var input = document.getElementById('sim-input');
            var btn = document.getElementById('sim-send-btn');
            var text = input.value.trim();
            if (!text) return;

            input.value = '';
            simHistory.push({ role: 'user', content: text });
            simAppendBubble('user', text);

            var typing = simAppendBubble('bot', 'Đang chạy qua Gateway Pipeline...');
            simFlowShowLoading(text);
            simBusy = true;
            btn.disabled = true;

            try {
                var cfgPayload = simReadConfig();
                if (simLeadName) cfgPayload.knownName = simLeadName;
                if (simLeadPhone) cfgPayload.knownPhone = simLeadPhone;
                if (simRollingSummary) cfgPayload.previousSummary = simRollingSummary;

                // Giữ đúng cửa sổ 10 tin nhắn gần nhất như Satek-Manage-BE + dồn trí nhớ xa vào previousSummary
                var windowMessages = simHistory.slice(-10);

                var res = await fetch(window.__SIM_ROUTES__.chat, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token())
                    },
                    body: JSON.stringify({
                        messages: windowMessages,
                        config: cfgPayload
                    })
                });
                var data = await res.json();
                typing.remove();

                if (data.system_prompt) {
                    simLastSystemPrompt = data.system_prompt;
                    var pre = document.getElementById('sim-prompt-preview');
                    if (!pre.hasAttribute('hidden')) pre.textContent = simLastSystemPrompt;
                }

                if (data.pool_usage) {
                    updatePoolQuotaWidgets(data.pool_usage);
                }

                if (!res.ok || !data.ok) {
                    simFlowReset();
                    simAppendBubble('error', 'Lỗi (' + res.status + '): ' + (data.error || data.message || 'Không thể kết nối AI'), data);
                } else {
                    if (data.parsed && typeof data.parsed === 'object') {
                        if (typeof data.parsed.name === 'string' && data.parsed.name.trim()) simLeadName = data.parsed.name.trim();
                        if (typeof data.parsed.phone === 'string' && data.parsed.phone.trim()) simLeadPhone = data.parsed.phone.trim();
                        if (typeof data.parsed.summary === 'string' && data.parsed.summary.trim()) simRollingSummary = data.parsed.summary.trim();
                    }
                    simHistory.push({ role: 'assistant', content: data.reply || data.raw_content });
                    simUpdateMemoryBar();
                    data._styleTag = (cfgPayload.tone || 'friendly') + ' · ' + String(cfgPayload.pronoun || '').split('(')[0].trim();
                    if (data.trace && Array.isArray(data.trace.steps)) {
                        var runIdx = simTraceRuns.push({
                            turn: simTraceRuns.length + 1,
                            query: text,
                            duration_ms: data.duration_ms || data.trace.total_ms || 0,
                            trace: data.trace
                        }) - 1;
                        data._traceRunIdx = runIdx;
                        simFlowRenderRun(runIdx, false);
                    }
                    simAppendBubble('bot', data.reply || '(Trống)', data);
                }
            } catch (err) {
                typing.remove();
                simFlowReset();
                simAppendBubble('error', 'Lỗi mạng: ' + (err && err.message ? err.message : String(err)));
            } finally {
                simBusy = false;
                btn.disabled = false;
                input.focus();
            }
        }

        if (window.__SIM_INITIAL_ID__) {
            simOpenProfile(window.__SIM_INITIAL_ID__, false);
        }
