function getCsrfHeaders() {
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    return {
        'Content-Type': 'application/json',
        'X-CSRF-Token': token
    };
}

function showToast(message, type = 'info') {
    const stack = document.getElementById('orbitToastStack');
    if (!stack) return;
    const icons = {
        success: '<i class="bi bi-check-circle-fill text-success fs-6"></i>',
        error: '<i class="bi bi-exclamation-circle-fill text-danger fs-6"></i>',
        info: '<i class="bi bi-info-circle-fill text-info fs-6"></i>'
    };
    const toast = document.createElement('div');
    toast.className = 'orbit-toast';
    toast.innerHTML = `${icons[type] || icons.info}<span></span>`;
    toast.querySelector('span').textContent = message;
    stack.appendChild(toast);

    setTimeout(() => {
        toast.classList.add('is-hiding');
        setTimeout(() => toast.remove(), 240);
    }, 3100);
}

function orbitConfirm({ title = 'Are you sure?', message = '', confirmText = 'Delete', icon = 'bi-trash3' }) {
    return new Promise((resolve) => {
        const modalEl = document.getElementById('confirmActionModal');
        const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
        document.getElementById('confirmActionTitle').textContent = title;
        document.getElementById('confirmActionMessage').textContent = message;
        document.getElementById('confirmActionIcon').className = `bi ${icon}`;
        const okBtn = document.getElementById('confirmActionOkBtn');
        okBtn.textContent = confirmText;

        let settled = false;
        const onConfirm = () => {
            settled = true;
            modal.hide();
            resolve(true);
        };
        const onHide = () => {
            okBtn.removeEventListener('click', onConfirm);
            modalEl.removeEventListener('hidden.bs.modal', onHide);
            if (!settled) resolve(false);
        };

        okBtn.addEventListener('click', onConfirm, { once: true });
        modalEl.addEventListener('hidden.bs.modal', onHide, { once: true });
        modal.show();
    });
}

// In-Place Dashboard Refresh (no full browser reload)
async function refreshDashboardContent(url = window.location.href) {
    try {
        const res = await fetch(url, { credentials: 'same-origin' });
        if (!res.ok) throw new Error('Refresh failed');
        const html = await res.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');

        ['.sidebar-scroll', '.sidebar-progress-card', '.sidebar-profile-pill', '.greeting-pill', '.metric-ribbon', '.task-list-wrap', '.activity-card'].forEach(sel => {
            const cur = document.querySelector(sel);
            const next = doc.querySelector(sel);
            if (cur && next) {
                cur.innerHTML = next.innerHTML;
                if (sel === '.sidebar-progress-card') {
                    cur.setAttribute('style', next.getAttribute('style') || '');
                }
            }
        });

        const curCatSelect = document.getElementById('taskCategory');
        const nextCatSelect = doc.getElementById('taskCategory');
        if (curCatSelect && nextCatSelect) {
            curCatSelect.innerHTML = nextCatSelect.innerHTML;
            if (window.syncLiquidSelects) window.syncLiquidSelects();
        }

        const savedGrad = localStorage.getItem('orbit_avatar_grad_' + (window.ORBIT_USER_ID || 0));
        if (savedGrad && AVATAR_GRADIENTS[savedGrad]) {
            setAvatarGradient(savedGrad, false);
        }
        if (typeof updateTaskCountdowns === 'function') updateTaskCountdowns();
    } catch (err) {
        console.warn('In-place refresh fallback:', err);
        window.location.href = url;
    }
}

const taskModalEl = document.getElementById('taskModal');
const taskModal = new bootstrap.Modal(taskModalEl);

// Fluid Sliding Pill Indicator Engine
function moveSlideIndicator(containerSelector, activeSelector, radius = '12px', instant = false) {
    const container = document.querySelector(containerSelector);
    const active = container?.querySelector(activeSelector);
    if (!container || !active || container.offsetParent === null) return;

    let indicator = container.querySelector(':scope > .slide-pill-indicator');
    if (!indicator) {
        indicator = document.createElement('div');
        indicator.className = 'slide-pill-indicator';
        indicator.style.borderRadius = radius;
        container.insertBefore(indicator, container.firstChild);
        instant = true;
    }

    if (instant) indicator.style.transition = 'none';
    indicator.style.width = active.offsetWidth + 'px';
    indicator.style.height = active.offsetHeight + 'px';
    indicator.style.transform = `translate3d(${active.offsetLeft}px, ${active.offsetTop}px, 0)`;
    if (instant) {
        void indicator.offsetWidth;
        indicator.style.transition = '';
    }
}

function syncAllSlideIndicators(instant = false) {
    moveSlideIndicator('.settings-tabs', '.settings-tab-btn.active', '10px', instant);
    moveSlideIndicator('.theme-segmented', '.theme-seg-btn.active', '12px', instant);
    moveSlideIndicator('#chimeOptionsGrid', '.chime-chip.active', '999px', instant);
}

document.getElementById('settingsModal')?.addEventListener('shown.bs.modal', () => {
    syncAllSlideIndicators(true);
});

// Cross-Page Sidebar Sliding Pill Effect
(function initSidebarSlide() {
    const scrollWrap = document.querySelector('.sidebar-scroll');
    if (!scrollWrap) return;

    scrollWrap.querySelectorAll('a.nav-link-custom').forEach(link => {
        link.addEventListener('click', () => {
            const prevActive = scrollWrap.querySelector('.nav-link-custom.active');
            if (prevActive) {
                const wrapRect = scrollWrap.getBoundingClientRect();
                const prevRect = prevActive.getBoundingClientRect();
                sessionStorage.setItem('orbit_sidebar_prev', JSON.stringify({
                    top: prevRect.top - wrapRect.top + scrollWrap.scrollTop,
                    height: prevRect.height
                }));
            }
        });
    });

    const saved = sessionStorage.getItem('orbit_sidebar_prev');
    const newActive = scrollWrap.querySelector('.nav-link-custom.active');
    if (saved && newActive) {
        sessionStorage.removeItem('orbit_sidebar_prev');
        try {
            const prev = JSON.parse(saved);
            const wrapRect = scrollWrap.getBoundingClientRect();
            const newRect = newActive.getBoundingClientRect();
            const targetTop = newRect.top - wrapRect.top + scrollWrap.scrollTop;

            if (Math.abs(prev.top - targetTop) > 2) {
                const ghost = document.createElement('div');
                ghost.className = 'sidebar-slide-ghost';
                ghost.style.top = '0px';
                ghost.style.height = prev.height + 'px';
                ghost.style.transform = `translateY(${prev.top}px)`;
                newActive.style.transition = 'none';
                newActive.style.background = 'transparent';
                newActive.style.borderColor = 'transparent';
                newActive.style.boxShadow = 'none';
                scrollWrap.appendChild(ghost);

                requestAnimationFrame(() => {
                    requestAnimationFrame(() => {
                        ghost.style.height = newRect.height + 'px';
                        ghost.style.transform = `translateY(${targetTop}px)`;
                        setTimeout(() => {
                            newActive.style.transition = '';
                            newActive.style.background = '';
                            newActive.style.borderColor = '';
                            newActive.style.boxShadow = '';
                            ghost.style.opacity = '0';
                            setTimeout(() => ghost.remove(), 220);
                        }, 430);
                    });
                });
            }
        } catch (e) { }
    }
})();

// Appearance Theme Switch (from Settings Hub)
async function setAppTheme(isDark) {
    document.documentElement.setAttribute('data-bs-theme', isDark ? 'dark' : 'light');
    const darkBtn = document.getElementById('themeDarkBtn');
    const lightBtn = document.getElementById('themeLightBtn');
    if (darkBtn && lightBtn) {
        darkBtn.classList.toggle('active', isDark);
        lightBtn.classList.toggle('active', !isDark);
        moveSlideIndicator('.theme-segmented', '.theme-seg-btn.active', '12px');
    }

    try {
        await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify({ action: 'dark_mode', dark_mode: isDark ? 1 : 0 })
        });
    } catch (err) {
        console.error('Failed to save dark mode preference:', err);
    }
}

function updateAvatarPreview(name) {
    const trimmed = (name || '').trim();
    const initialEl = document.getElementById('settingsAvatarInitial');
    const previewEl = document.getElementById('settingsPreviewName');
    if (initialEl) initialEl.textContent = (trimmed[0] || 'O').toUpperCase();
    if (previewEl) previewEl.textContent = trimmed || 'Orbit User';
}

function openLogoutConfirm() {
    const settingsEl = document.getElementById('settingsModal');
    const settingsInstance = bootstrap.Modal.getInstance(settingsEl);
    if (settingsInstance) settingsInstance.hide();
    setTimeout(() => {
        const logoutModal = new bootstrap.Modal(document.getElementById('logoutModal'));
        logoutModal.show();
    }, 180);
}

const AVATAR_GRADIENTS = {
    indigo: 'linear-gradient(135deg, #6366f1 0%, #06b6d4 100%)',
    rose: 'linear-gradient(135deg, #f43f5e 0%, #fb923c 100%)',
    emerald: 'linear-gradient(135deg, #10b981 0%, #06b6d4 100%)',
    amber: 'linear-gradient(135deg, #f59e0b 0%, #ef4444 100%)',
    violet: 'linear-gradient(135deg, #8b5cf6 0%, #ec4899 100%)'
};

function setAvatarGradient(key, save = true) {
    const grad = AVATAR_GRADIENTS[key] || AVATAR_GRADIENTS.indigo;
    ['sidebarAvatarBadge', 'settingsAvatarInitial'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.style.background = grad;
    });
    document.querySelectorAll('.avatar-swatch').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.grad === key);
    });
    if (save) {
        localStorage.setItem('orbit_avatar_grad_' + (window.ORBIT_USER_ID || 0), key);
    }
}

function switchSettingsTab(tab) {
    document.querySelectorAll('.settings-tab-btn').forEach(b => {
        b.classList.toggle('active', b.dataset.settingsTab === tab);
    });
    moveSlideIndicator('.settings-tabs', '.settings-tab-btn.active', '10px');
    ['profile', 'preferences', 'security'].forEach(p => {
        const pane = document.getElementById('settingsPane-' + p);
        if (pane) pane.classList.toggle('d-none', p !== tab);
    });
    if (tab === 'preferences') {
        requestAnimationFrame(() => {
            moveSlideIndicator('.theme-segmented', '.theme-seg-btn.active', '12px', true);
            moveSlideIndicator('#chimeOptionsGrid', '.chime-chip.active', '999px', true);
        });
    }
    const secForm = document.getElementById('passwordForm');
    const profFooter = document.getElementById('profileSettingsFooter');
    if (secForm) secForm.classList.toggle('d-none', tab !== 'security');
    if (profFooter) profFooter.classList.toggle('d-none', tab === 'security');
    document.getElementById('settingsModalAlert')?.classList.add('d-none');
}

function toggleSoundPreference(enabled) {
    localStorage.setItem('orbit_sound_enabled', enabled ? 'true' : 'false');
}

function syncDesktopNotifBadge() {
    const badge = document.getElementById('desktopNotifBadge');
    if (!badge) return;
    if (!('Notification' in window)) {
        badge.textContent = 'Unsupported';
        badge.className = 'badge rounded-pill bg-secondary bg-opacity-25 text-secondary';
        return;
    }
    const perm = Notification.permission;
    if (perm === 'granted') {
        badge.textContent = 'Enabled';
        badge.className = 'badge rounded-pill bg-success bg-opacity-25 text-success';
    } else if (perm === 'denied') {
        badge.textContent = 'Blocked';
        badge.className = 'badge rounded-pill bg-danger bg-opacity-25 text-danger';
    } else {
        badge.textContent = 'Off';
        badge.className = 'badge rounded-pill bg-warning bg-opacity-25 text-warning';
    }
}

async function handleTestDesktopNotif(btn) {
    if (typeof window.orbitRequestAndTestNotification !== 'function') {
        showToast('Notification engine still loading.', 'error');
        return;
    }
    const res = await window.orbitRequestAndTestNotification();
    syncDesktopNotifBadge();
    if (res.ok) {
        showToast('Test notification sent to your device!', 'success');
    } else if (res.reason === 'denied') {
        showToast('Notifications are blocked in your browser site settings.', 'error');
    } else {
        showToast('Please allow notifications when prompted.', 'info');
    }
}

syncDesktopNotifBadge();

const revealedEyeBtns = new Set();

function toggleSecurityPassword(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input || !btn) return;
    const showing = input.type === 'password';
    input.type = showing ? 'text' : 'password';
    btn.classList.toggle('is-revealed', showing);
    if (showing) revealedEyeBtns.add(btn);
    else revealedEyeBtns.delete(btn);

    if (!showing) {
        const pupil = btn.querySelector('.pw-eye-pupil');
        if (pupil) pupil.style.transform = 'translate(0px, 0px)';
    }

    btn.classList.remove('is-blinking');
    void btn.offsetWidth;
    btn.classList.add('is-blinking');
    setTimeout(() => btn.classList.remove('is-blinking'), 350);

    const wrap = btn.closest('.pw-field-wrap');
    if (wrap) {
        const sweep = document.createElement('span');
        sweep.className = 'pw-reveal-sweep';
        wrap.appendChild(sweep);
        setTimeout(() => sweep.remove(), 440);
    }
}

// Track cursor with open eyeballs only when show-password is active
document.addEventListener('mousemove', (e) => {
    if (revealedEyeBtns.size === 0) return;
    revealedEyeBtns.forEach(btn => {
        if (!btn.isConnected) {
            revealedEyeBtns.delete(btn);
            return;
        }
        const pupil = btn.querySelector('.pw-eye-pupil');
        if (!pupil) return;
        const rect = btn.getBoundingClientRect();
        const cx = rect.left + rect.width / 2;
        const cy = rect.top + rect.height / 2;
        const angle = Math.atan2(e.clientY - cy, e.clientX - cx);
        const dist = Math.min(2.6, Math.hypot(e.clientX - cx, e.clientY - cy) / 28);
        const tx = Math.cos(angle) * dist;
        const ty = Math.sin(angle) * dist;
        pupil.style.transform = `translate(${tx.toFixed(2)}px, ${ty.toFixed(2)}px)`;
    });
}, { passive: true });

function updatePasswordStrength() {
    const pw = document.getElementById('newPassword')?.value || '';
    const conf = document.getElementById('confirmPassword')?.value || '';
    const bars = document.getElementById('pwStrengthBars');
    const label = document.getElementById('pwStrengthLabel');
    const matchBadge = document.getElementById('pwMatchBadge');

    if (bars && label) {
        if (!pw) {
            bars.classList.add('d-none');
            label.classList.add('d-none');
        } else {
            bars.classList.remove('d-none');
            label.classList.remove('d-none');
            let score = 1;
            if (pw.length >= 8) score++;
            if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) score++;
            if (/[0-9]/.test(pw) && /[^A-Za-z0-9]/.test(pw)) score++;
            bars.dataset.level = String(score);
            const labels = ['', 'Weak', 'Fair', 'Good', 'Strong'];
            const colors = ['', 'text-danger', 'text-warning', 'text-info', 'text-success'];
            label.className = 'pw-strength-label ' + colors[score];
            label.textContent = labels[score];
        }
    }

    if (matchBadge) {
        if (!conf) {
            matchBadge.classList.add('d-none');
        } else {
            matchBadge.classList.remove('d-none');
            const matches = pw === conf;
            matchBadge.className = 'pw-match-badge ' + (matches ? 'text-success' : 'text-danger');
            matchBadge.innerHTML = matches ? '<i class="bi bi-check2-circle me-1"></i>Matches' : 'Mismatch';
        }
    }
}

function setThemeStyle(style, save = true) {
    if (style === 'nebula') {
        document.documentElement.setAttribute('data-orbit-theme', 'nebula');
    } else {
        document.documentElement.removeAttribute('data-orbit-theme');
        style = 'default';
    }
    document.querySelectorAll('#themeStyleGrid .theme-style-card').forEach(card => {
        card.classList.toggle('active', card.dataset.themeStyle === style);
    });
    if (save) {
        localStorage.setItem('orbit_theme_style_' + (window.ORBIT_USER_ID || 0), style);
    }
}

function selectChimeTone(tone, preview = true) {
    localStorage.setItem('orbit_sound_tone', tone);
    document.querySelectorAll('#chimeOptionsGrid .chime-chip').forEach(chip => {
        chip.classList.toggle('active', chip.dataset.tone === tone);
    });
    moveSlideIndicator('#chimeOptionsGrid', '.chime-chip.active', '999px', !preview);
    if (preview && typeof window.orbitTestChime === 'function') {
        window.orbitTestChime(tone);
    }
}

async function testReminderChime(btn) {
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="bi bi-volume-up-fill text-info"></i> Playing...';
    }
    try {
        if (typeof window.orbitTestChime === 'function') {
            await window.orbitTestChime();
        }
    } finally {
        setTimeout(() => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-volume-up"></i> Test';
            }
        }, 850);
    }
}

// Restore saved avatar gradient & sound preference on load
(function initProfilePrefs() {
    const savedGrad = localStorage.getItem('orbit_avatar_grad_' + (window.ORBIT_USER_ID || 0));
    if (savedGrad && AVATAR_GRADIENTS[savedGrad]) {
        setAvatarGradient(savedGrad, false);
    }
    const soundSwitch = document.getElementById('soundAlertSwitch');
    if (soundSwitch) {
        soundSwitch.checked = localStorage.getItem('orbit_sound_enabled') !== 'false';
    }
    const savedTone = localStorage.getItem('orbit_sound_tone') || 'orbit';
    selectChimeTone(savedTone, false);
    const savedThemeStyle = localStorage.getItem('orbit_theme_style_' + (window.ORBIT_USER_ID || 0)) || 'default';
    setThemeStyle(savedThemeStyle, false);
})();

async function handlePasswordSubmit(event) {
    event.preventDefault();
    const alertEl = document.getElementById('settingsModalAlert');
    const curEl = document.getElementById('currentPassword');
    const newPw = document.getElementById('newPassword').value;
    const confPw = document.getElementById('confirmPassword').value;
    const saveBtn = document.getElementById('savePasswordBtn');

    alertEl.classList.add('d-none');
    alertEl.classList.remove('alert-success', 'alert-danger');

    if (newPw !== confPw) {
        alertEl.textContent = 'New passwords do not match.';
        alertEl.classList.add('alert-danger');
        alertEl.classList.remove('d-none');
        return;
    }

    saveBtn.disabled = true;
    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify({
                action: 'change_password',
                current_password: curEl ? curEl.value : '',
                new_password: newPw
            })
        });
        const result = await res.json();
        if (result.success) {
            alertEl.textContent = result.message || 'Password updated!';
            alertEl.classList.add('alert-success');
            alertEl.classList.remove('d-none');
            document.getElementById('passwordForm').reset();
        } else {
            alertEl.textContent = result.message || 'Could not update password.';
            alertEl.classList.add('alert-danger');
            alertEl.classList.remove('d-none');
        }
    } catch (err) {
        alertEl.textContent = 'Server connection error.';
        alertEl.classList.add('alert-danger');
        alertEl.classList.remove('d-none');
    } finally {
        saveBtn.disabled = false;
    }
}

// Instant Toggle Task Complete via Fetch (Optimistic UI — zero flicker)
async function toggleTaskComplete(taskId, checkbox) {
    const row = document.getElementById(`task-card-${taskId}`);
    const targetDone = checkbox.checked;

    if (row) {
        row.classList.toggle('is-done', targetDone);
        if (targetDone) {
            row.classList.add('just-completed');
            setTimeout(() => row.classList.remove('just-completed'), 520);
        } else {
            row.classList.remove('just-completed');
        }
    }

    try {
        const response = await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify({ action: 'toggle', task_id: taskId })
        });
        const result = await response.json();

        if (result.success) {
            if (row) row.classList.toggle('is-done', !!result.is_completed);
            if (result.next_created) {
                await refreshDashboardContent();
                showToast('Completed! Next recurring task scheduled.', 'success');
            } else {
                if (result.stats) {
                    updateStatsUI(result.stats);
                }
                showToast(result.is_completed ? 'Task completed!' : 'Task reopened.', 'success');
            }
        } else {
            checkbox.checked = !targetDone;
            if (row) row.classList.toggle('is-done', !targetDone);
            showToast(result.message || 'Error updating task.', 'error');
        }
    } catch (err) {
        console.error(err);
        checkbox.checked = !targetDone;
        if (row) row.classList.toggle('is-done', !targetDone);
        showToast('Connection error occurred.', 'error');
    }
}

// Live Statistics Updater
function updateStatsUI(stats) {
    document.getElementById('stat-total').textContent = stats.total;
    document.getElementById('stat-completed').textContent = stats.completed;
    document.getElementById('stat-pending').textContent = stats.pending;
    document.getElementById('stat-rate').textContent = `${stats.completion_rate}%`;
    document.getElementById('stat-rate-badge').textContent = `${stats.completion_rate}%`;
    const bar = document.getElementById('stat-progress-bar');
    if (bar) bar.style.width = `${stats.completion_rate}%`;

    const finishedEl = document.getElementById('stat-finished-label');
    const leftEl = document.getElementById('stat-left-label');
    if (finishedEl) finishedEl.textContent = `${stats.completed} done`;
    if (leftEl) leftEl.textContent = `${stats.pending} left`;

    const card = document.querySelector('.sidebar-progress-card');
    if (card) card.style.setProperty('--orbit-pct', stats.completion_rate);
    const ring = document.getElementById('orbitRingFill');
    if (ring) {
        const circ = 113.1;
        ring.style.strokeDashoffset = (circ - (circ * stats.completion_rate) / 100).toFixed(2);
    }
}

/* Prepare Modal for Creating Task */
function prepareCreateTask() {
    document.getElementById('taskForm').reset();
    document.getElementById('modalTaskId').value = '';
    document.getElementById('taskModalLabel').textContent = 'Create Task';
    document.getElementById('modalAlert').classList.add('d-none');
    document.getElementById('subtasksSection').classList.add('d-none');
    document.getElementById('subtasksList').innerHTML = '';
    const alarmEl = document.getElementById('taskAlarmMode');
    if (alarmEl) alarmEl.checked = false;
    if (window.syncLiquidSelects) window.syncLiquidSelects();
}

function handleAlarmToggle(enabled) {
    if (enabled) {
        const offsetEl = document.getElementById('taskReminderOffset');
        if (offsetEl && offsetEl.value === '') {
            offsetEl.value = '0';
            if (window.syncLiquidSelects) window.syncLiquidSelects();
        }
    }
}

function setTaskAlarmFlag(id, enabled) {
    if (!id) return;
    try {
        const list = JSON.parse(localStorage.getItem('orbit_alarm_tasks') || '[]').map(Number);
        const set = new Set(list);
        if (enabled) set.add(Number(id));
        else set.delete(Number(id));
        localStorage.setItem('orbit_alarm_tasks', JSON.stringify([...set]));
    } catch (e) {}
}

function getTaskAlarmFlag(id) {
    try {
        const list = JSON.parse(localStorage.getItem('orbit_alarm_tasks') || '[]').map(Number);
        return list.includes(Number(id));
    } catch (e) {
        return false;
    }
}

// Open Modal and Populate for Editing
async function openEditTask(taskId) {
    prepareCreateTask();
    document.getElementById('taskModalLabel').textContent = 'Edit Task';

    try {
        const response = await fetch(`api/tasks.php?action=get&task_id=${taskId}`);
        const data = await response.json();

        if (data.success && data.task) {
            const t = data.task;
            document.getElementById('modalTaskId').value = t.id;
            document.getElementById('taskTitle').value = t.title;
            document.getElementById('taskDescription').value = t.description || '';
            document.getElementById('taskCategory').value = t.category_id || '';
            document.getElementById('taskPriority').value = t.priority || 'medium';
            document.getElementById('taskRecurrence').value = t.recurrence || 'none';
            document.getElementById('taskDueDate').value = t.due_date || '';
            document.getElementById('taskDueTime').value = t.due_time || '';
            const offsetVal = (t.reminder_offset !== null && t.reminder_offset !== undefined && t.reminder_offset !== '')
                ? String(t.reminder_offset)
                : '';
            document.getElementById('taskReminderOffset').value = offsetVal;
            const alarmEl = document.getElementById('taskAlarmMode');
            if (alarmEl) alarmEl.checked = getTaskAlarmFlag(t.id);
            document.getElementById('subtasksSection').classList.remove('d-none');
            renderSubtasks(t.subtasks || []);
            if (window.syncLiquidSelects) window.syncLiquidSelects();
            taskModal.show();
        } else {
            showToast(data.message || 'Task could not be loaded.', 'error');
        }
    } catch (err) {
        showToast('Could not retrieve task.', 'error');
    }
}

// Submit Task Form (Add / Edit) via Fetch
async function handleTaskSubmit(event) {
    event.preventDefault();
    const form = event.target;
    const taskId = document.getElementById('modalTaskId').value;
    const isEdit = !!taskId;

    const payload = {
        action: isEdit ? 'update' : 'create',
        task_id: taskId,
        title: form.title.value,
        description: form.description.value,
        category_id: form.category_id.value,
        priority: form.priority.value,
        recurrence: form.recurrence ? form.recurrence.value : 'none',
        due_date: form.due_date.value,
        due_time: form.due_time.value,
        reminder_offset: form.reminder_offset.value
    };

    const alertEl = document.getElementById('modalAlert');
    alertEl.classList.add('d-none');

    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify(payload)
        });
        const result = await res.json();

        if (result.success) {
            const savedId = isEdit ? taskId : result.id;
            const alarmOn = !!document.getElementById('taskAlarmMode')?.checked;
            setTaskAlarmFlag(savedId, alarmOn);
            taskModal.hide();
            await refreshDashboardContent();
            if (typeof window.orbitCheckRemindersNow === 'function') window.orbitCheckRemindersNow();
            showToast(isEdit ? 'Task updated!' : 'Task created!', 'success');
        } else {
            alertEl.textContent = result.message || 'Error saving task.';
            alertEl.classList.remove('d-none');
        }
    } catch (err) {
        alertEl.textContent = 'Server connection error.';
        alertEl.classList.remove('d-none');
    }
}

// Delete Task with Smooth Exit Animation
async function deleteTask(taskId) {
    const ok = await orbitConfirm({
        title: 'Delete this task?',
        message: 'This task and its subtasks will be permanently removed.',
        confirmText: 'Delete'
    });
    if (!ok) return;

    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify({ action: 'delete', task_id: taskId })
        });
        const result = await res.json();

        if (result.success) {
            const row = document.getElementById(`task-card-${taskId}`);
            if (row) {
                row.style.opacity = '0';
                row.style.transform = 'scale(0.96) translateY(-4px)';
                setTimeout(() => {
                    row.remove();
                    if (result.stats) updateStatsUI(result.stats);
                }, 220);
            }
            showToast('Task deleted.', 'success');
        } else {
            showToast(result.message || 'Could not delete task.', 'error');
        }
    } catch (err) {
        showToast('Connection error occurred.', 'error');
    }
}

// Handle Category Creation via AJAX
async function handleCategorySubmit(event) {
    event.preventDefault();
    const form = event.target;
    const name = form.name.value.trim();
    const color = form.color.value;
    const alertEl = document.getElementById('categoryModalAlert');
    const submitBtn = document.getElementById('saveCategoryBtn');

    if (!name) return;

    alertEl.classList.add('d-none');
    submitBtn.disabled = true;
    submitBtn.textContent = 'Creating...';

    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify({
                action: 'create_category',
                name: name,
                color: color
            })
        });
        const result = await res.json();

        if (result.success) {
            const catModalEl = document.getElementById('categoryModal');
            const catModal = bootstrap.Modal.getInstance(catModalEl) || new bootstrap.Modal(catModalEl);
            catModal.hide();
            form.reset();
            await refreshDashboardContent();
            showToast('Category created!', 'success');
        } else {
            alertEl.textContent = result.message || 'Error creating category.';
            alertEl.classList.remove('d-none');
        }
    } catch (err) {
        alertEl.textContent = 'Server connection error.';
        alertEl.classList.remove('d-none');
    } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = 'Create';
    }
}

// Auto-detect Browser Timezone into Settings Dropdown
function detectBrowserTimezone() {
    try {
        const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
        const select = document.getElementById('userTimezone');
        if (tz && select.querySelector(`option[value="${tz}"]`)) {
            select.value = tz;
            if (window.syncLiquidSelects) window.syncLiquidSelects();
        }
    } catch (e) {
        console.warn('Could not detect browser timezone:', e);
    }
}

// Save Profile & Workspace Settings (Username + Timezone)
async function handleSettingsSubmit(event) {
    event.preventDefault();
    const username = document.getElementById('settingsUsername').value.trim();
    const timezone = document.getElementById('userTimezone').value;
    const alertEl = document.getElementById('settingsModalAlert');
    const saveBtn = document.getElementById('saveSettingsBtn');

    alertEl.classList.add('d-none');
    alertEl.classList.remove('alert-success', 'alert-danger');
    saveBtn.disabled = true;
    saveBtn.textContent = 'Saving...';

    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify({
                action: 'update_profile',
                username: username,
                timezone: timezone
            })
        });
        const result = await res.json();

        if (result.success) {
            const modalEl = document.getElementById('settingsModal');
            const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            modal.hide();
            await refreshDashboardContent();
            showToast('Profile & settings saved!', 'success');
        } else {
            alertEl.textContent = result.message || 'Failed to update profile.';
            alertEl.classList.add('alert-danger');
            alertEl.classList.remove('d-none');
        }
    } catch (err) {
        alertEl.textContent = 'Server connection error.';
        alertEl.classList.add('alert-danger');
        alertEl.classList.remove('d-none');
    } finally {
        saveBtn.disabled = false;
        saveBtn.textContent = 'Save Changes';
    }
}

// Delete Custom Category
async function deleteCategory(categoryId, name) {
    const ok = await orbitConfirm({
        title: `Delete "${name}"?`,
        message: 'Tasks in this category will remain unassigned.',
        confirmText: 'Delete',
        icon: 'bi-folder-x'
    });
    if (!ok) return;
    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify({ action: 'delete_category', category_id: categoryId })
        });
        const result = await res.json();
        if (result.success) {
            const targetUrl = window.location.search.includes(`category=${categoryId}`) ? 'index.php' : window.location.href;
            if (targetUrl === 'index.php') history.replaceState(null, '', 'index.php');
            await refreshDashboardContent(targetUrl);
            showToast(`Category "${name}" deleted.`, 'success');
        } else {
            showToast(result.message || 'Could not delete category.', 'error');
        }
    } catch (err) {
        showToast('Connection error occurred.', 'error');
    }
}

// Clear All Completed Tasks
async function clearCompletedTasks() {
    const ok = await orbitConfirm({
        title: 'Clear completed tasks?',
        message: 'All finished tasks will be permanently deleted.',
        confirmText: 'Clear All',
        icon: 'bi-check2-all'
    });
    if (!ok) return;
    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify({ action: 'clear_completed' })
        });
        const result = await res.json();
        if (result.success) {
            await refreshDashboardContent();
            showToast('Completed tasks cleared.', 'success');
        } else {
            showToast(result.message || 'Failed to clear completed tasks.', 'error');
        }
    } catch (err) {
        showToast('Connection error occurred.', 'error');
    }
}

// Subtasks Checklist Rendering & Actions
function renderSubtasks(subtasks) {
    const list = document.getElementById('subtasksList');
    list.innerHTML = '';
    if (!subtasks || subtasks.length === 0) {
        list.innerHTML = '<div class="text-muted small fst-italic">No steps added yet.</div>';
        return;
    }
    subtasks.forEach(s => {
        const item = document.createElement('div');
        item.className = 'd-flex align-items-center justify-content-between gap-2 px-2 py-1 rounded';
        item.style.background = 'var(--input-bg)';
        item.innerHTML = `
            <label class="d-flex align-items-center gap-2 flex-grow-1 mb-0 small" style="cursor:pointer;">
                <input type="checkbox" class="form-check-input mt-0" ${s.is_completed == 1 ? 'checked' : ''} onchange="toggleSubtask(${s.id}, this)">
                <span class="${s.is_completed == 1 ? 'text-decoration-line-through text-secondary' : ''}"></span>
            </label>
            <button type="button" class="btn btn-link btn-sm text-danger p-0" title="Remove step" onclick="deleteSubtask(${s.id}, this)">
                <i class="bi bi-x-lg" style="font-size: 0.75rem;"></i>
            </button>
        `;
        item.querySelector('span').textContent = s.title;
        list.appendChild(item);
    });
}

async function addSubtask() {
    const taskId = document.getElementById('modalTaskId').value;
    const input = document.getElementById('newSubtaskInput');
    const title = input.value.trim();
    if (!taskId || !title) return;

    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify({ action: 'add_subtask', task_id: taskId, title: title })
        });
        const result = await res.json();
        if (result.success && result.subtask) {
            input.value = '';
            const refreshed = await fetch(`api/tasks.php?action=get&task_id=${taskId}`);
            const data = await refreshed.json();
            if (data.success && data.task) {
                renderSubtasks(data.task.subtasks || []);
            }
        } else {
            showToast(result.message || 'Could not add subtask.', 'error');
        }
    } catch (err) {
        showToast('Connection error occurred.', 'error');
    }
}

async function toggleSubtask(subtaskId, checkbox) {
    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify({ action: 'toggle_subtask', subtask_id: subtaskId })
        });
        const result = await res.json();
        const labelSpan = checkbox.closest('label').querySelector('span');
        if (result.success) {
            labelSpan.className = result.is_completed ? 'text-decoration-line-through text-secondary' : '';
        } else {
            checkbox.checked = !checkbox.checked;
        }
    } catch (err) {
        checkbox.checked = !checkbox.checked;
    }
}

async function deleteSubtask(subtaskId, btn) {
    const taskId = document.getElementById('modalTaskId').value;
    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify({ action: 'delete_subtask', subtask_id: subtaskId })
        });
        const result = await res.json();
        if (result.success && taskId) {
            const refreshed = await fetch(`api/tasks.php?action=get&task_id=${taskId}`);
            const data = await refreshed.json();
            if (data.success && data.task) {
                renderSubtasks(data.task.subtasks || []);
            }
        }
    } catch (err) {
        showToast('Connection error occurred.', 'error');
    }
}
// Category & Settings modals: allow dropdowns to overflow cleanly
document.querySelectorAll('.modal-content.glass-card').forEach(el => {
    el.style.overflow = 'visible';
});

// Liquid Glass Fluid Dropdown Enhancer (Apple / Oppo ColorOS style)
(function initLiquidSelects() {
    const enhanced = [];

    document.querySelectorAll('select.filter-select').forEach(select => {
        if (select.dataset.liquidDone) return;
        select.dataset.liquidDone = '1';

        const wrap = document.createElement('div');
        wrap.className = 'liquid-select-wrap' + (select.classList.contains('w-100') ? ' w-100-wrap' : '');

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'liquid-select-trigger';

        const labelSpan = document.createElement('span');
        labelSpan.className = 'text-truncate';

        const chevron = document.createElement('i');
        chevron.className = 'bi bi-chevron-down liquid-chevron';

        trigger.appendChild(labelSpan);
        trigger.appendChild(chevron);

        const menu = document.createElement('div');
        menu.className = 'liquid-select-menu';

        const renderOptions = () => {
            menu.innerHTML = '';
            const selectedOpt = select.options[select.selectedIndex];
            labelSpan.textContent = selectedOpt ? selectedOpt.textContent : '';

            Array.from(select.options).forEach((opt, idx) => {
                const item = document.createElement('div');
                item.className = 'liquid-select-option' + (idx === select.selectedIndex ? ' is-selected' : '');

                const text = document.createElement('span');
                text.textContent = opt.textContent;
                item.appendChild(text);

                if (idx === select.selectedIndex) {
                    const check = document.createElement('i');
                    check.className = 'bi bi-check2 text-primary';
                    item.appendChild(check);
                }

                item.addEventListener('click', (e) => {
                    e.stopPropagation();
                    select.selectedIndex = idx;
                    wrap.classList.remove('open');
                    renderOptions();
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                });

                menu.appendChild(item);
            });
        };

        renderOptions();

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            const wasOpen = wrap.classList.contains('open');
            document.querySelectorAll('.liquid-select-wrap.open').forEach(w => w.classList.remove('open'));
            if (!wasOpen) {
                wrap.classList.add('open');
                const activeItem = menu.querySelector('.is-selected');
                if (activeItem) activeItem.scrollIntoView({ block: 'nearest' });
            }
        });

        select.style.display = 'none';
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(select);
        wrap.appendChild(trigger);
        wrap.appendChild(menu);

        enhanced.push(renderOptions);
    });

    document.addEventListener('click', () => {
        document.querySelectorAll('.liquid-select-wrap.open').forEach(w => w.classList.remove('open'));
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            document.querySelectorAll('.liquid-select-wrap.open').forEach(w => w.classList.remove('open'));
        }
    });

    window.syncLiquidSelects = () => {
        enhanced.forEach(fn => fn());
        if (window.syncLiquidDates) window.syncLiquidDates();
        if (window.syncLiquidTimes) window.syncLiquidTimes();
    };
})();

// Liquid Glass Custom Date Picker (replaces native OS date popup)
(function initLiquidDatePickers() {
    const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    const DAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];
    const syncList = [];

    document.querySelectorAll('input[type="date"].search-input-custom').forEach(input => {
        const wrap = document.createElement('div');
        wrap.className = 'liquid-date-wrap';

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'liquid-date-trigger';

        const labelSpan = document.createElement('span');
        const icon = document.createElement('i');
        icon.className = 'bi bi-calendar3 opacity-75';
        trigger.appendChild(labelSpan);
        trigger.appendChild(icon);

        const popover = document.createElement('div');
        popover.className = 'liquid-date-popover';
        popover.addEventListener('click', e => e.stopPropagation());

        const now = new Date();
        let viewYear = now.getFullYear();
        let viewMonth = now.getMonth();

        function fmtYMD(d) {
            const m = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return `${d.getFullYear()}-${m}-${day}`;
        }

        function updateLabel() {
            if (input.value) {
                const [y, m, d] = input.value.split('-').map(Number);
                const dt = new Date(y, m - 1, d);
                labelSpan.textContent = dt.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
                trigger.classList.remove('is-placeholder');
            } else {
                labelSpan.textContent = 'Select due date';
                trigger.classList.add('is-placeholder');
            }
        }

        function renderCalendar() {
            popover.innerHTML = '';

            const head = document.createElement('div');
            head.className = 'liquid-date-head';

            const prevBtn = document.createElement('button');
            prevBtn.type = 'button';
            prevBtn.className = 'liquid-date-nav';
            prevBtn.innerHTML = '<i class="bi bi-chevron-left"></i>';
            prevBtn.onclick = () => {
                viewMonth--;
                if (viewMonth < 0) { viewMonth = 11; viewYear--; }
                renderCalendar();
            };

            const title = document.createElement('div');
            title.className = 'liquid-date-month';
            title.textContent = `${MONTHS[viewMonth]} ${viewYear}`;

            const nextBtn = document.createElement('button');
            nextBtn.type = 'button';
            nextBtn.className = 'liquid-date-nav';
            nextBtn.innerHTML = '<i class="bi bi-chevron-right"></i>';
            nextBtn.onclick = () => {
                viewMonth++;
                if (viewMonth > 11) { viewMonth = 0; viewYear++; }
                renderCalendar();
            };

            head.append(prevBtn, title, nextBtn);
            popover.appendChild(head);

            const wk = document.createElement('div');
            wk.className = 'liquid-date-weekdays';
            DAYS.forEach(d => {
                const s = document.createElement('span');
                s.textContent = d;
                wk.appendChild(s);
            });
            popover.appendChild(wk);

            const grid = document.createElement('div');
            grid.className = 'liquid-date-grid';

            const firstDay = new Date(viewYear, viewMonth, 1).getDay();
            const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
            const prevDays = new Date(viewYear, viewMonth, 0).getDate();
            const todayStr = fmtYMD(new Date());

            for (let i = firstDay - 1; i >= 0; i--) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'liquid-date-day is-muted';
                btn.textContent = prevDays - i;
                btn.onclick = () => {
                    const dt = new Date(viewYear, viewMonth - 1, prevDays - i);
                    setDateValue(fmtYMD(dt));
                };
                grid.appendChild(btn);
            }

            for (let d = 1; d <= daysInMonth; d++) {
                const dateStr = `${viewYear}-${String(viewMonth + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'liquid-date-day';
                if (dateStr === todayStr) btn.classList.add('is-today');
                if (dateStr === input.value) btn.classList.add('is-selected');
                btn.textContent = d;
                btn.onclick = () => setDateValue(dateStr);
                grid.appendChild(btn);
            }

            const totalCells = firstDay + daysInMonth;
            const trailing = (7 - (totalCells % 7)) % 7;
            for (let i = 1; i <= trailing; i++) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'liquid-date-day is-muted';
                btn.textContent = i;
                btn.onclick = () => {
                    const dt = new Date(viewYear, viewMonth + 1, i);
                    setDateValue(fmtYMD(dt));
                };
                grid.appendChild(btn);
            }

            popover.appendChild(grid);

            const foot = document.createElement('div');
            foot.className = 'liquid-date-foot';

            const todayBtn = document.createElement('button');
            todayBtn.type = 'button';
            todayBtn.className = 'liquid-date-quick';
            todayBtn.textContent = 'Today';
            todayBtn.onclick = () => setDateValue(fmtYMD(new Date()));

            const tmrBtn = document.createElement('button');
            tmrBtn.type = 'button';
            tmrBtn.className = 'liquid-date-quick';
            tmrBtn.textContent = 'Tomorrow';
            tmrBtn.onclick = () => {
                const t = new Date();
                t.setDate(t.getDate() + 1);
                setDateValue(fmtYMD(t));
            };

            const clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'liquid-date-quick text-danger';
            clearBtn.textContent = 'Clear';
            clearBtn.onclick = () => setDateValue('');

            foot.append(todayBtn, tmrBtn, clearBtn);
            popover.appendChild(foot);
        }

        function setDateValue(val) {
            input.value = val;
            if (val) {
                const [y, m] = val.split('-').map(Number);
                viewYear = y;
                viewMonth = m - 1;
            }
            updateLabel();
            wrap.classList.remove('open');
        }

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            const wasOpen = wrap.classList.contains('open');
            document.querySelectorAll('.liquid-select-wrap.open, .liquid-date-wrap.open').forEach(w => w.classList.remove('open'));
            if (!wasOpen) {
                if (input.value) {
                    const [y, m] = input.value.split('-').map(Number);
                    viewYear = y;
                    viewMonth = m - 1;
                }
                renderCalendar();
                wrap.classList.add('open');
            }
        });

        input.style.display = 'none';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);
        wrap.appendChild(trigger);
        wrap.appendChild(popover);

        updateLabel();
        syncList.push(updateLabel);
    });

    document.addEventListener('click', () => {
        document.querySelectorAll('.liquid-date-wrap.open').forEach(w => w.classList.remove('open'));
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            document.querySelectorAll('.liquid-date-wrap.open').forEach(w => w.classList.remove('open'));
        }
    });

    window.syncLiquidDates = () => syncList.forEach(fn => fn());
})();

// Liquid Glass Custom Time Picker (replaces native OS time popup)
(function initLiquidTimePickers() {
    const syncList = [];

    document.querySelectorAll('input[type="time"].search-input-custom').forEach(input => {
        const wrap = document.createElement('div');
        wrap.className = 'liquid-time-wrap';

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'liquid-date-trigger';

        const labelSpan = document.createElement('span');
        const icon = document.createElement('i');
        icon.className = 'bi bi-clock opacity-75';
        trigger.appendChild(labelSpan);
        trigger.appendChild(icon);

        const popover = document.createElement('div');
        popover.className = 'liquid-time-popover';
        popover.addEventListener('click', e => e.stopPropagation());

        let selHour12 = 9;
        let selMinute = 0;
        let selPeriod = 'AM';

        function parseFromInput() {
            if (!input.value) return;
            const [hh, mm] = input.value.split(':').map(Number);
            if (isNaN(hh) || isNaN(mm)) return;
            selPeriod = hh >= 12 ? 'PM' : 'AM';
            selHour12 = hh % 12 === 0 ? 12 : hh % 12;
            selMinute = mm;
        }

        function commitTime() {
            let h24 = selHour12 % 12;
            if (selPeriod === 'PM') h24 += 12;
            input.value = `${String(h24).padStart(2, '0')}:${String(selMinute).padStart(2, '0')}`;
            updateLabel();
        }

        function updateLabel() {
            if (input.value) {
                parseFromInput();
                labelSpan.textContent = `${selHour12}:${String(selMinute).padStart(2, '0')} ${selPeriod}`;
                trigger.classList.remove('is-placeholder');
            } else {
                labelSpan.textContent = 'Select due time';
                trigger.classList.add('is-placeholder');
            }
        }

        function renderColumns() {
            popover.innerHTML = '';
            parseFromInput();

            const cols = document.createElement('div');
            cols.className = 'liquid-time-cols';

            const hourCol = document.createElement('div');
            hourCol.className = 'liquid-time-col';
            for (let h = 1; h <= 12; h++) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'liquid-time-item' + (h === selHour12 ? ' is-selected' : '');
                btn.textContent = String(h).padStart(2, '0');
                btn.onclick = () => {
                    selHour12 = h;
                    commitTime();
                    renderColumns();
                };
                hourCol.appendChild(btn);
            }

            const minCol = document.createElement('div');
            minCol.className = 'liquid-time-col';
            for (let m = 0; m < 60; m++) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'liquid-time-item' + (m === selMinute ? ' is-selected' : '');
                btn.textContent = String(m).padStart(2, '0');
                btn.onclick = () => {
                    selMinute = m;
                    commitTime();
                    renderColumns();
                };
                minCol.appendChild(btn);
            }

            const ampmCol = document.createElement('div');
            ampmCol.className = 'liquid-time-col';
            ['AM', 'PM'].forEach(p => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'liquid-time-item' + (p === selPeriod ? ' is-selected' : '');
                btn.textContent = p;
                btn.onclick = () => {
                    selPeriod = p;
                    commitTime();
                    renderColumns();
                };
                ampmCol.appendChild(btn);
            });

            cols.append(hourCol, minCol, ampmCol);
            popover.appendChild(cols);

            const foot = document.createElement('div');
            foot.className = 'liquid-date-foot';

            const nowBtn = document.createElement('button');
            nowBtn.type = 'button';
            nowBtn.className = 'liquid-date-quick';
            nowBtn.textContent = 'Now';
            nowBtn.onclick = () => {
                const d = new Date();
                input.value = `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
                updateLabel();
                wrap.classList.remove('open');
            };

            const doneBtn = document.createElement('button');
            doneBtn.type = 'button';
            doneBtn.className = 'liquid-date-quick';
            doneBtn.textContent = 'Done';
            doneBtn.onclick = () => {
                if (!input.value) commitTime();
                wrap.classList.remove('open');
            };

            const clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'liquid-date-quick text-danger';
            clearBtn.textContent = 'Clear';
            clearBtn.onclick = () => {
                input.value = '';
                updateLabel();
                wrap.classList.remove('open');
            };

            foot.append(nowBtn, doneBtn, clearBtn);
            popover.appendChild(foot);

            requestAnimationFrame(() => {
                [hourCol, minCol].forEach(c => {
                    const sel = c.querySelector('.is-selected');
                    if (sel) sel.scrollIntoView({ block: 'center' });
                });
            });
        }

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            const wasOpen = wrap.classList.contains('open');
            document.querySelectorAll('.liquid-select-wrap.open, .liquid-date-wrap.open, .liquid-time-wrap.open').forEach(w => w.classList.remove('open'));
            if (!wasOpen) {
                renderColumns();
                wrap.classList.add('open');
            }
        });

        input.style.display = 'none';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);
        wrap.appendChild(trigger);
        wrap.appendChild(popover);

        updateLabel();
        syncList.push(updateLabel);
    });

    document.addEventListener('click', () => {
        document.querySelectorAll('.liquid-time-wrap.open').forEach(w => w.classList.remove('open'));
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            document.querySelectorAll('.liquid-time-wrap.open').forEach(w => w.classList.remove('open'));
        }
    });

    window.syncLiquidTimes = () => syncList.forEach(fn => fn());
})();

// Pin / Star Task (Optimistic UI + Live Refresh)
async function togglePinTask(taskId, btn) {
    const wasPinned = btn?.classList.contains('is-pinned');
    if (btn) {
        btn.classList.toggle('is-pinned', !wasPinned);
        const icon = btn.querySelector('i');
        if (icon) icon.className = !wasPinned ? 'bi bi-star-fill text-warning' : 'bi bi-star';
    }
    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify({ action: 'toggle_pin', task_id: taskId })
        });
        const result = await res.json();
        if (result.success) {
            await refreshDashboardContent();
            showToast(result.is_pinned ? 'Task pinned to top.' : 'Task unpinned.', 'success');
        } else {
            showToast(result.message || 'Could not update pin.', 'error');
        }
    } catch (err) {
        showToast('Connection error occurred.', 'error');
    }
}

// Live Task Countdowns (ticks every 1s)
function updateTaskCountdowns() {
    const nowSec = Math.floor(Date.now() / 1000);
    let shouldPollReminders = false;

    document.querySelectorAll('.pill-countdown[data-due-ts]').forEach(pill => {
        if (pill.closest('.task-row.is-done')) return;
        const dueTs = parseInt(pill.dataset.dueTs, 10);
        if (!dueTs) return;
        const diff = dueTs - nowSec;
        const textEl = pill.querySelector('.countdown-text');
        if (!textEl) return;

        if (diff > 0) {
            pill.dataset.wasPositive = '1';
        } else if (pill.dataset.wasPositive === '1' && !pill.dataset.triggeredDue) {
            pill.dataset.triggeredDue = '1';
            shouldPollReminders = true;
        }

        const abs = Math.abs(diff);
        const d = Math.floor(abs / 86400);
        const h = Math.floor((abs % 86400) / 3600);
        const m = Math.floor((abs % 3600) / 60);
        const s = abs % 60;

        let fmt = '';
        if (d > 0) fmt = `${d}d ${h}h`;
        else if (h > 0) fmt = `${h}h ${m}m`;
        else if (m > 0) fmt = `${m}m ${String(s).padStart(2, '0')}s`;
        else fmt = `${s}s`;

        const isOverdue = diff < 0;
        if (isOverdue !== pill.classList.contains('is-overdue')) {
            pill.classList.toggle('is-overdue', isOverdue);
        }
        const nextText = isOverdue ? `Overdue · ${fmt}` : `${fmt} left`;
        if (textEl.textContent !== nextText) {
            textEl.textContent = nextText;
        }
    });

    if (shouldPollReminders && typeof window.orbitCheckRemindersNow === 'function') {
        window.orbitCheckRemindersNow();
    }
}
updateTaskCountdowns();
setInterval(() => {
    if (!document.hidden) updateTaskCountdowns();
}, 1000);
document.addEventListener('visibilitychange', () => {
    if (!document.hidden) updateTaskCountdowns();
});

// Auto-sync browser timezone if account is still on default UTC
(function autoSyncDefaultTimezone() {
    if (window.ORBIT_USER_TZ !== 'UTC') return;
    try {
        const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
        if (tz && tz !== 'UTC') {
            fetch('api/tasks.php', {
                method: 'POST',
                headers: getCsrfHeaders(),
                body: JSON.stringify({ action: 'set_timezone', timezone: tz })
            }).then(r => r.json()).then(res => {
                if (res.success) {
                    window.ORBIT_USER_TZ = tz;
                    const sel = document.getElementById('userTimezone');
                    if (sel && sel.querySelector(`option[value="${tz}"]`)) {
                        sel.value = tz;
                        if (window.syncLiquidSelects) window.syncLiquidSelects();
                    }
                }
            }).catch(() => {});
        }
    } catch (e) {}
})();

// Focus Timer (Pomodoro) Engine
const focusState = {
    mode: 'focus',
    secondsLeft: 25 * 60,
    running: false,
    timerId: null
};

function renderFocusClock() {
    const el = document.getElementById('focusTimerClock');
    if (!el) return;
    const m = String(Math.floor(focusState.secondsLeft / 60)).padStart(2, '0');
    const s = String(focusState.secondsLeft % 60).padStart(2, '0');
    el.textContent = `${m}:${s}`;
}

function startFocusTimer(taskId, title) {
    const widget = document.getElementById('focusTimerWidget');
    const titleEl = document.getElementById('focusTaskTitle');
    if (!widget || !titleEl) return;

    titleEl.textContent = title || 'Focus Session';
    focusState.mode = 'focus';
    focusState.secondsLeft = 25 * 60;
    focusState.running = true;
    widget.classList.remove('d-none');
    updateFocusButtons();
    renderFocusClock();
    startFocusInterval();
    showToast(`Focus timer started for "${title}"`, 'info');
}

function startFocusInterval() {
    clearInterval(focusState.timerId);
    focusState.timerId = setInterval(() => {
        if (!focusState.running) return;
        focusState.secondsLeft--;
        renderFocusClock();
        if (focusState.secondsLeft <= 0) {
            clearInterval(focusState.timerId);
            focusState.running = false;
            updateFocusButtons();
            if (typeof window.orbitTestChime === 'function') window.orbitTestChime();
            showToast(focusState.mode === 'focus' ? 'Focus session complete! Take a 5m break.' : 'Break finished! Ready to focus.', 'success');
        }
    }, 1000);
}

function updateFocusButtons() {
    const playBtn = document.getElementById('focusPlayPauseBtn');
    if (playBtn) {
        playBtn.innerHTML = focusState.running ? '<i class="bi bi-pause-fill"></i>' : '<i class="bi bi-play-fill"></i>';
    }
    document.getElementById('focusModeBtn')?.classList.toggle('active', focusState.mode === 'focus');
    document.getElementById('breakModeBtn')?.classList.toggle('active', focusState.mode === 'break');
}

function toggleFocusPause() {
    focusState.running = !focusState.running;
    updateFocusButtons();
    if (focusState.running) startFocusInterval();
}

function resetFocusTimer() {
    focusState.secondsLeft = focusState.mode === 'focus' ? 25 * 60 : 5 * 60;
    focusState.running = false;
    clearInterval(focusState.timerId);
    updateFocusButtons();
    renderFocusClock();
}

function switchFocusMode(mode) {
    focusState.mode = mode;
    resetFocusTimer();
}

function closeFocusTimer() {
    clearInterval(focusState.timerId);
    focusState.running = false;
    document.getElementById('focusTimerWidget')?.classList.add('d-none');
}

// Quick-Add Inline Task Creation
async function handleQuickAdd(event) {
    event.preventDefault();
    const input = document.getElementById('quickAddInput');
    const title = (input?.value || '').trim();
    if (!title) return;

    input.disabled = true;
    try {
        const res = await fetch('api/tasks.php', {
            method: 'POST',
            headers: getCsrfHeaders(),
            body: JSON.stringify({
                action: 'create',
                title: title,
                description: '',
                category_id: window.ORBIT_ACTIVE_CATEGORY || '',
                priority: 'medium',
                due_date: window.ORBIT_ACTIVE_STATUS === 'today' ? window.ORBIT_TODAY_STR : '',
                due_time: '',
                reminder_offset: ''
            })
        });
        const result = await res.json();
        if (result.success) {
            input.value = '';
            await refreshDashboardContent();
            showToast('Task added!', 'success');
        } else {
            showToast(result.message || 'Could not add task.', 'error');
        }
    } catch (err) {
        showToast('Connection error occurred.', 'error');
    } finally {
        const el = document.getElementById('quickAddInput');
        if (el) el.disabled = false;
    }
}

function toggleMobileSidebar(force) {
    const sidebar = document.querySelector('.app-sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    if (!sidebar || !backdrop) return;
    const open = typeof force === 'boolean' ? force : !sidebar.classList.contains('is-open');
    sidebar.classList.toggle('is-open', open);
    backdrop.classList.toggle('show', open);
}

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') toggleMobileSidebar(false);
});

document.querySelectorAll('.app-sidebar [data-bs-toggle="modal"]').forEach(el => {
    el.addEventListener('click', () => toggleMobileSidebar(false));
});

// Smooth Text Materialize Engine (characters fade/glide in & out inside text inputs)
(function initSmoothTyping() {
    const inputs = document.querySelectorAll('input.search-input-custom[type="text"], input.search-input-custom:not([type])');
    if (!inputs.length) return;

    const smoothInputRenderers = new WeakMap();
    const syncStyleCallbacks = [];

    inputs.forEach(input => {
        const wrap = document.createElement('div');
        wrap.className = 'fluid-text-wrap';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        const mirror = document.createElement('div');
        mirror.className = 'fluid-text-mirror';
        wrap.appendChild(mirror);

        let prevText = input.value || '';

        function syncMirrorStyle() {
            const cs = getComputedStyle(input);
            mirror.style.paddingLeft = cs.paddingLeft;
            mirror.style.paddingRight = cs.paddingRight;
            mirror.style.font = cs.font;
            mirror.style.letterSpacing = cs.letterSpacing;
        }
        syncMirrorStyle();
        syncStyleCallbacks.push(syncMirrorStyle);

        function renderText(nextText, animate = true) {
            const hasSelection = (input.selectionStart !== input.selectionEnd);
            const overflows = input.scrollWidth > input.clientWidth + 2;

            if (!nextText || hasSelection || overflows) {
                input.classList.remove('is-fluid-mirrored');
                mirror.style.display = 'none';
                prevText = nextText;
                return;
            }

            input.classList.add('is-fluid-mirrored');
            mirror.style.display = 'flex';
            mirror.scrollLeft = input.scrollLeft;

            if (!animate) {
                mirror.innerHTML = '';
                for (const ch of nextText) {
                    const s = document.createElement('span');
                    s.className = 'f-char';
                    s.textContent = ch;
                    mirror.appendChild(s);
                }
                prevText = nextText;
                return;
            }

            // Find common prefix length
            let prefix = 0;
            const minLen = Math.min(prevText.length, nextText.length);
            while (prefix < minLen && prevText[prefix] === nextText[prefix]) prefix++;

            const isDeleting = nextText.length < prevText.length;
            mirror.innerHTML = '';

            for (let i = 0; i < nextText.length; i++) {
                const s = document.createElement('span');
                s.className = 'f-char' + (!isDeleting && i >= prefix ? ' char-enter' : '');
                s.textContent = nextText[i];
                mirror.appendChild(s);
            }

            if (isDeleting && prevText.length - nextText.length <= 3) {
                const deleted = prevText.slice(prefix, prefix + (prevText.length - nextText.length));
                const refNode = mirror.children[prefix] || null;
                for (const ch of deleted) {
                    const ex = document.createElement('span');
                    ex.className = 'f-char char-exit';
                    ex.textContent = ch;
                    mirror.insertBefore(ex, refNode);
                    setTimeout(() => ex.remove(), 145);
                }
            }

            prevText = nextText;
        }

        renderText(input.value || '', false);
        smoothInputRenderers.set(input, () => renderText(input.value, false));

        input.addEventListener('input', () => renderText(input.value, true));
        input.addEventListener('scroll', () => { mirror.scrollLeft = input.scrollLeft; }, { passive: true });

        // Keep mirror synced when JS sets input.value (e.g. openEditTask / prepareCreateTask)
        const desc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
        Object.defineProperty(input, 'value', {
            get() { return desc.get.call(this); },
            set(v) {
                desc.set.call(this, v);
                renderText(String(v ?? ''), false);
            }
        });
    });

    document.addEventListener('selectionchange', () => {
        const renderer = smoothInputRenderers.get(document.activeElement);
        if (renderer) renderer();
    });

    window.addEventListener('resize', () => {
        syncStyleCallbacks.forEach(fn => fn());
    }, { passive: true });
})();

// Global Tactile Press Feedback for Every Button & Interactive Control
document.addEventListener('click', (e) => {
    const target = e.target.closest(
        'button, .btn, .row-action-btn, .btn-new-task, .btn-ghost-pill, ' +
        '.btn-add-category, .btn-clear-cat, .page-link, .liquid-select-trigger'
    );
    if (!target) return;
    target.classList.remove('is-pressed');
    void target.offsetWidth; // restart animation cleanly
    target.classList.add('is-pressed');
    setTimeout(() => target.classList.remove('is-pressed'), 480);
});
