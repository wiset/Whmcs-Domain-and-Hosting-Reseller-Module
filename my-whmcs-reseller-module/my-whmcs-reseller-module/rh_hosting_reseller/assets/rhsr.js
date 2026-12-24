/* RH Hosting Reseller - VPS / licence screens (customer area + admin service page) and small helpers for the hosting page. */
(function () {
    'use strict';

    function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; }
    function btn(label, cls, onClick) { var b = el('button', 'rhsr-btn ' + (cls || ''), label); b.type = 'button'; if (onClick) b.addEventListener('click', onClick); return b; }
    function copyText(text, button) {
        function done() { if (!button) return; var o = button.textContent; button.textContent = 'Copied!'; setTimeout(function () { button.textContent = o; }, 1200); }
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done); return; }
        var ta = document.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); done(); } catch (e) { /* ignore */ }
        document.body.removeChild(ta);
    }

    // helpers for the server-rendered hosting page
    document.addEventListener('click', function (e) {
        var c = e.target.closest('[data-rhsr-copy]');
        if (c) { var t = document.querySelector(c.getAttribute('data-rhsr-copy')); if (t) copyText(t.value || t.textContent, c); }
        var s = e.target.closest('[data-rhsr-toggle]');
        if (s) { var i = document.querySelector(s.getAttribute('data-rhsr-toggle')); if (i) { var show = i.type === 'password'; i.type = show ? 'text' : 'password'; s.textContent = show ? 'Hide' : 'Show'; } }
    });

    function toast(root, type, text) {
        var box = root.querySelector('.rhsr-toasts');
        if (!box) { box = el('div', 'rhsr-toasts'); root.insertBefore(box, root.firstChild); }
        var t = el('div', 'rhsr-toast rhsr-toast-' + type, text);
        box.appendChild(t);
        setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, type === 'bad' ? 9000 : 5000);
    }
    function confirmBox(title, text, danger) {
        return new Promise(function (resolve) {
            var overlay = el('div', 'rhsr-overlay'), box = el('div', 'rhsr-modal');
            box.appendChild(el('h4', '', title)); box.appendChild(el('p', '', text));
            var row = el('div', 'rhsr-modal-actions');
            function close(v) { document.body.removeChild(overlay); resolve(v); }
            row.appendChild(btn('Cancel', '', function () { close(false); }));
            row.appendChild(btn('Confirm', danger ? 'rhsr-danger' : 'rhsr-primary', function () { close(true); }));
            box.appendChild(row); overlay.appendChild(box);
            overlay.addEventListener('click', function (ev) { if (ev.target === overlay) close(false); });
            document.body.appendChild(overlay);
        });
    }

    function init(root) {
        var type = root.getAttribute('data-type'), ajax = root.getAttribute('data-ajax'), token = root.getAttribute('data-token');
        var caps = {};
        (root.getAttribute('data-caps') || '').split(',').forEach(function (c) { if (c) caps[c] = true; });
        var app = el('div', 'rhsr-app');
        root.innerHTML = '';
        root.appendChild(app);

        function post(op, data) {
            var body = new URLSearchParams();
            body.set('rh_op', op);
            body.set('token', token || (window.csrfToken || ''));
            Object.keys(data || {}).forEach(function (k) { body.set(k, data[k]); });
            return fetch(ajax, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.text(); })
                .then(function (t) { try { return JSON.parse(t); } catch (e) { return { status: 'error', message: 'Unexpected answer from the server. Reload the page and try again.' }; } })
                .catch(function () { return { status: 'error', message: 'Connection problem. Please try again.' }; });
        }
        function run(op, data, okText, busyBtn) {
            if (busyBtn) busyBtn.disabled = true;
            return post(op, data).then(function (r) {
                if (busyBtn) busyBtn.disabled = false;
                if (r.status === 'success') toast(root, 'ok', okText || r.message || 'Done.'); else toast(root, 'bad', r.message || 'Something went wrong.');
                return r;
            });
        }
        function card(title) { var c = el('section', 'rhsr-card'); if (title) c.appendChild(el('h3', '', title)); app.appendChild(c); return c; }

        if (type === 'vps') vps(); else license();

        // ============================================================ VPS
        function vps() {
            var statusMap = { running: ['Running', 'ok'], stopped: ['Stopped', 'bad'], busy: ['Working…', 'warn'], error: ['Error', 'bad'], unknown: ['Unknown', 'warn'] };
            var specs = card('Server'), specsBody = el('div', 'rhsr-specs'), head = el('div', 'rhsr-spechead'), badge = el('span', 'rhsr-badge', 'Loading…');
            head.appendChild(badge); head.appendChild(btn('↻ Refresh', 'rhsr-small', function () { loadInfo(); }));
            specs.appendChild(head); specs.appendChild(specsBody);
            var pollTimer = null;

            function spec(k, v, copy) {
                var d = el('div', 'rhsr-spec'); d.appendChild(el('span', 'k', k));
                var val = el('span', 'v', v || '—'); d.appendChild(val);
                if (copy && v) { val.appendChild(document.createTextNode(' ')); val.appendChild(btn('Copy', 'rhsr-tiny', function (ev) { copyText(v, ev.target); })); }
                specsBody.appendChild(d);
            }
            function loadInfo(quiet) {
                if (!quiet) { badge.textContent = 'Loading…'; badge.className = 'rhsr-badge'; }
                return post('info').then(function (r) {
                    specsBody.innerHTML = '';
                    if (r.status !== 'success') { badge.textContent = 'Unavailable'; badge.className = 'rhsr-badge rhsr-bad'; specsBody.appendChild(el('p', 'rhsr-muted', r.message || 'Server information is not available right now.')); return r; }
                    var d = r.data, st = statusMap[d.status] || [d.status, 'warn'];
                    badge.textContent = st[0]; badge.className = 'rhsr-badge rhsr-' + st[1];
                    spec('Name', d.name); spec('IP address', d.ip, true); if (d.ipv6) spec('IPv6', d.ipv6, true);
                    spec('Region', d.region); spec('Operating system', d.os); spec('CPU', d.cpu ? d.cpu + ' vCPU' : '');
                    spec('Memory', d.ram_mb ? (d.ram_mb / 1024).toFixed(d.ram_mb % 1024 ? 1 : 0) + ' GB' : '');
                    spec('Disk', d.disk_mb ? (d.disk_mb / 1024).toFixed(0) + ' GB' : ''); spec('Plan', d.plan);
                    spec('Created', d.created ? d.created.substring(0, 10) : '');
                    return r;
                });
            }
            function watch() {
                clearInterval(pollTimer);
                var n = 0;
                pollTimer = setInterval(function () {
                    n++;
                    loadInfo(true).then(function (r) { if (n > 24 || (r && r.data && r.data.status !== 'busy' && n > 2)) clearInterval(pollTimer); });
                }, 5000);
            }

            if (caps.power) {
                var pw = card('Power'), row = el('div', 'rhsr-row');
                [['start', '▶ Start', 'rhsr-primary', false], ['restart', '↻ Restart', '', true], ['shutdown', '⏻ Shut down', '', true], ['stop', '■ Force stop', 'rhsr-danger', true]].forEach(function (a) {
                    row.appendChild(btn(a[1], a[2], function (ev) {
                        var go = function () { run('power', { op: a[0] }, 'Command sent.', ev.target).then(function (r) { if (r.status === 'success') watch(); }); };
                        if (a[3]) confirmBox(a[1].replace(/^\S+\s/, ''), 'Send this command to the server now?', a[0] === 'stop').then(function (ok) { if (ok) go(); }); else go();
                    }));
                });
                pw.appendChild(row);
            }

            if (caps.snapshots) {
                var sn = card('Snapshots'), list = el('div', 'rhsr-list'), form = el('div', 'rhsr-inline');
                var name = el('input'); name.type = 'text'; name.maxLength = 24; name.placeholder = 'Snapshot name';
                form.appendChild(name);
                var loadSnaps;
                form.appendChild(btn('📷 Create snapshot', 'rhsr-primary', function (ev) {
                    run('snapshot_create', { name: name.value }, 'Snapshot requested.', ev.target).then(function (r) { if (r.status === 'success') { name.value = ''; setTimeout(loadSnaps, 2500); } });
                }));
                sn.appendChild(form); sn.appendChild(list);
                loadSnaps = function () {
                    list.innerHTML = '';
                    post('snapshots').then(function (r) {
                        if (r.status !== 'success') { list.appendChild(el('p', 'rhsr-muted', r.message)); return; }
                        if (!r.data.length) { list.appendChild(el('p', 'rhsr-muted', 'No snapshots yet.')); return; }
                        r.data.forEach(function (s) {
                            var it = el('div', 'rhsr-item'), info = el('div');
                            info.appendChild(el('strong', '', s.name)); info.appendChild(el('small', 'rhsr-muted', ' ' + (s.created || ''))); it.appendChild(info);
                            var acts = el('div', 'rhsr-row');
                            acts.appendChild(btn('Restore', 'rhsr-small', function (ev) {
                                confirmBox('Restore snapshot', 'The server returns to "' + s.name + '". Everything changed since then is lost and the server restarts.', true).then(function (ok) {
                                    if (ok) run('snapshot_rollback', { snapshotId: s.id }, 'Rollback started.', ev.target).then(function (r2) { if (r2.status === 'success') watch(); });
                                });
                            }));
                            acts.appendChild(btn('Delete', 'rhsr-small rhsr-danger', function (ev) {
                                confirmBox('Delete snapshot', 'Delete "' + s.name + '"? This cannot be undone.', true).then(function (ok) {
                                    if (ok) run('snapshot_delete', { snapshotId: s.id }, 'Snapshot deleted.', ev.target).then(function (r2) { if (r2.status === 'success') loadSnaps(); });
                                });
                            }));
                            it.appendChild(acts); list.appendChild(it);
                        });
                    });
                };
                loadSnaps();
            }

            if (caps.rename || caps.rebuild || caps.rescue || caps.password) {
                var mg = card('Manage');
                if (caps.rename) {
                    var rn = el('div', 'rhsr-block'); rn.appendChild(el('label', '', 'Server name'));
                    var rf = el('div', 'rhsr-inline'), ri = el('input'); ri.type = 'text'; ri.maxLength = 63; ri.placeholder = 'New name';
                    rf.appendChild(ri); rf.appendChild(btn('Rename', '', function (ev) { run('rename', { name: ri.value }, 'Name updated.', ev.target).then(function (r) { if (r.status === 'success') { ri.value = ''; loadInfo(true); } }); }));
                    rn.appendChild(rf); mg.appendChild(rn);
                }
                if (caps.password) {
                    var pb = el('div', 'rhsr-block'); pb.appendChild(el('label', '', 'Reset root password'));
                    var pf = el('div', 'rhsr-inline'), pi = el('input'); pi.type = 'text'; pi.autocomplete = 'off'; pi.placeholder = 'New password (min 8, upper/lower case, number, symbol)';
                    pf.appendChild(pi);
                    pf.appendChild(btn('Generate', 'rhsr-small', function () {
                        var A = 'ABCDEFGHJKLMNPQRSTUVWXYZ', a = 'abcdefghijkmnopqrstuvwxyz', n = '23456789', s = '!@#$%&*_-+', all = A + a + n + s, out = [A, a, n, s].map(function (set) { return set[Math.floor(Math.random() * set.length)]; });
                        var buf = new Uint32Array(14); (window.crypto || window.msCrypto).getRandomValues(buf);
                        for (var i = 0; i < buf.length; i++) out.push(all[buf[i] % all.length]);
                        pi.value = out.sort(function () { return Math.random() - 0.5; }).join('');
                    }));
                    pf.appendChild(btn('Set password', '', function (ev) {
                        if (!pi.value) return;
                        confirmBox('Reset root password', 'The server\'s root password will be changed. Save the new password first.', false).then(function (ok) { if (ok) run('password', { password: pi.value }, 'Password change requested.', ev.target).then(function (r) { if (r.status === 'success') pi.value = ''; }); });
                    }));
                    pb.appendChild(pf); mg.appendChild(pb);
                }
                if (caps.rebuild) {
                    var rb = el('div', 'rhsr-block'); rb.appendChild(el('label', '', 'Reinstall operating system'));
                    var bf = el('div', 'rhsr-inline'), sel = el('select'); sel.appendChild(new Option('Loading…', ''));
                    bf.appendChild(sel);
                    bf.appendChild(btn('Reinstall', 'rhsr-danger', function (ev) {
                        if (!sel.value) return;
                        confirmBox('Reinstall ' + sel.options[sel.selectedIndex].text, 'ALL DATA ON THE SERVER WILL BE ERASED. This cannot be undone.', true).then(function (ok) { if (ok) run('rebuild', { imageId: sel.value }, 'Reinstall started.', ev.target).then(function (r) { if (r.status === 'success') watch(); }); });
                    }));
                    rb.appendChild(bf); mg.appendChild(rb);
                    post('images').then(function (r) { sel.innerHTML = ''; sel.appendChild(new Option('Select an operating system…', '')); if (r.status === 'success') r.data.forEach(function (i) { sel.appendChild(new Option(i.name, i.id)); }); });
                }
                if (caps.rescue) {
                    var rs = el('div', 'rhsr-block'); rs.appendChild(el('label', '', 'Rescue mode'));
                    rs.appendChild(el('p', 'rhsr-muted', 'Boots a recovery system so you can repair a server that will not start.'));
                    rs.appendChild(btn('Start rescue mode', '', function (ev) {
                        confirmBox('Rescue mode', 'The server restarts into a rescue system.', false).then(function (ok) { if (ok) run('rescue', {}, 'Rescue mode started.', ev.target).then(function (r) { if (r.status === 'success') watch(); }); });
                    }));
                    mg.appendChild(rs);
                }
            }
            loadInfo();
        }

        // ============================================================ LICENCE
        function license() {
            var c = card('License'), body = el('div', 'rhsr-specs'); c.appendChild(body);
            var left = null;
            function spec(k, v, copy) {
                var d = el('div', 'rhsr-spec'); d.appendChild(el('span', 'k', k)); var val = el('span', 'v', v == null || v === '' ? '—' : v); d.appendChild(val);
                if (copy && v) { val.appendChild(document.createTextNode(' ')); val.appendChild(btn('Copy', 'rhsr-tiny', function (ev) { copyText(v, ev.target); })); }
                body.appendChild(d);
            }
            function load() {
                body.innerHTML = '';
                post('info').then(function (r) {
                    if (r.status !== 'success') { body.appendChild(el('p', 'rhsr-muted', r.message || 'Licence information is not available yet.')); return; }
                    var d = r.data; left = d.reissues_left;
                    spec('Product', d.product); spec('Licensed IP', d.ip, true); spec('License key', d.license_key, true); spec('Status', d.status); spec('IP changes left', String(d.reissues_left));
                });
            }
            if (caps.changeip) {
                var ic = card('Change licensed IP');
                ic.appendChild(el('p', 'rhsr-muted', 'Move the licence to a new server. The number of changes is limited.'));
                var f = el('div', 'rhsr-inline'), inp = el('input'); inp.type = 'text'; inp.placeholder = 'New server IP address';
                f.appendChild(inp);
                f.appendChild(btn('Change IP', 'rhsr-primary', function (ev) {
                    if (!inp.value.trim()) return;
                    confirmBox('Change licensed IP', 'The licence will be moved to ' + inp.value.trim() + (left != null ? '. You have ' + left + ' change(s) left.' : '.'), false).then(function (ok) {
                        if (ok) run('changeip', { ip: inp.value.trim() }, 'The licensed IP address was changed.', ev.target).then(function (r) { if (r.status === 'success') { inp.value = ''; load(); } });
                    });
                }));
                ic.appendChild(f);
            }
            if (caps.help) {
                var hc = card('Installation'), out = el('div');
                hc.appendChild(el('p', 'rhsr-muted', 'Run these commands as root on the licensed server to install and activate the license.'));
                hc.appendChild(btn('Show installation commands', '', function (ev) {
                    out.innerHTML = '';
                    run('help', {}, 'Instructions loaded.', ev.target).then(function (r) {
                        if (r.status !== 'success') return;
                        var wrap = el('div', 'rhsr-codewrap'), pre = el('pre', 'rhsr-pre', r.data.text || '');
                        wrap.appendChild(btn('Copy', 'rhsr-tiny rhsr-copy', function (e2) { copyText(pre.textContent, e2.target); })); wrap.appendChild(pre); out.appendChild(wrap);
                    });
                }));
                hc.appendChild(out);
            }
            load();
        }
    }

    function boot() { document.querySelectorAll('.rhsr[data-type]').forEach(init); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
