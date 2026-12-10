/**
 * Orbit - Smart Reminder & Alarm Engine
 * Handles background polling, Web Audio chimes, browser desktop notifications,
 * and interactive glassmorphic snooze/dismiss alerts.
 */

(function () {
    'use strict';

    // Track active task IDs currently shown to avoid duplicate popups
    const activeAlerts = new Set();
    const alarmLoops = new Map();
    let audioCtx = null;

    function isAlarmTask(taskId) {
        try {
            const list = JSON.parse(localStorage.getItem('orbit_alarm_tasks') || '[]').map(Number);
            return list.includes(Number(taskId));
        } catch (e) {
            return false;
        }
    }

    function startAlarmLoop(taskId) {
        if (alarmLoops.has(taskId)) return;
        playAlarmRing();
        const id = setInterval(() => playAlarmRing(), 1800);
        alarmLoops.set(taskId, id);
    }

    // Real rhythmic 4-pulse alarm clock ringtone (for Alarm Ring Mode)
    async function playAlarmRing() {
        if (localStorage.getItem('orbit_sound_enabled') === 'false') return;
        try {
            const ctx = await getAudioContext();
            if (!ctx) return;
            const now = ctx.currentTime;
            const pulses = [0, 0.16, 0.32, 0.48];
            pulses.forEach((offset, idx) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'triangle';
                osc.frequency.setValueAtTime(idx % 2 === 0 ? 880 : 1046.5, now + offset);
                gain.gain.setValueAtTime(0.0001, now + offset);
                gain.gain.linearRampToValueAtTime(0.36, now + offset + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.001, now + offset + 0.12);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + offset);
                osc.stop(now + offset + 0.13);
            });
        } catch (e) {
            console.warn('[Orbit Reminders] Alarm ring prevented:', e);
        }
    }

    function stopAlarmLoop(taskId) {
        const id = alarmLoops.get(taskId);
        if (id) {
            clearInterval(id);
            alarmLoops.delete(taskId);
        }
    }

    // Initialize Web Audio Context lazily on user interaction
    async function getAudioContext() {
        if (!audioCtx) {
            const AudioContextClass = window.AudioContext || window.webkitAudioContext;
            if (AudioContextClass) {
                audioCtx = new AudioContextClass();
            }
        }
        if (audioCtx && audioCtx.state === 'suspended') {
            try {
                await audioCtx.resume();
            } catch (err) {
                console.warn('[Orbit Reminders] AudioContext resume failed:', err);
            }
        }
        return audioCtx;
    }

    // Tone presets synthesized via Web Audio API
    const CHIME_PRESETS = {
        orbit: [
            { freq: 587.33, delay: 0,    dur: 0.45, gain: 0.35, type: 'sine' },
            { freq: 880.00, delay: 0.18, dur: 0.70, gain: 0.40, type: 'sine' }
        ],
        crystal: [
            { freq: 1046.50, delay: 0,    dur: 0.35, gain: 0.24, type: 'triangle' },
            { freq: 1318.51, delay: 0.10, dur: 0.40, gain: 0.24, type: 'sine' },
            { freq: 1567.98, delay: 0.20, dur: 0.65, gain: 0.28, type: 'sine' }
        ],
        pulse: [
            { freq: 392.00, delay: 0,    dur: 0.22, gain: 0.38, type: 'sine' },
            { freq: 493.88, delay: 0.14, dur: 0.32, gain: 0.38, type: 'sine' }
        ],
        zen: [
            { freq: 329.63, delay: 0,    dur: 1.15, gain: 0.34, type: 'sine' },
            { freq: 493.88, delay: 0.03, dur: 1.00, gain: 0.18, type: 'sine' }
        ],
        ping: [
            { freq: 880.00,  delay: 0,    dur: 0.18, gain: 0.30, type: 'sine' },
            { freq: 880.00,  delay: 0.16, dur: 0.18, gain: 0.30, type: 'sine' },
            { freq: 1108.73, delay: 0.32, dur: 0.48, gain: 0.36, type: 'sine' }
        ]
    };

    // Play the selected reminder chime
    async function playChime(force = false, toneOverride = null) {
        if (!force && localStorage.getItem('orbit_sound_enabled') === 'false') {
            return;
        }
        try {
            const ctx = await getAudioContext();
            if (!ctx) return;

            const toneKey = toneOverride || localStorage.getItem('orbit_sound_tone') || 'orbit';
            const notes = CHIME_PRESETS[toneKey] || CHIME_PRESETS.orbit;
            const now = ctx.currentTime;

            notes.forEach(n => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = n.type || 'sine';
                osc.frequency.setValueAtTime(n.freq, now + n.delay);
                gain.gain.setValueAtTime(0.0001, now + n.delay);
                gain.gain.linearRampToValueAtTime(n.gain, now + n.delay + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.001, now + n.delay + n.dur);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + n.delay);
                osc.stop(now + n.delay + n.dur + 0.05);
            });
        } catch (e) {
            console.warn('[Orbit Reminders] Audio chime prevented:', e);
        }
    }

    // Request desktop notification permission on first user gesture
    function initNotificationPermission() {
        if (!('Notification' in window)) return;
        if (Notification.permission === 'default') {
            const requestOnGesture = () => {
                Notification.requestPermission();
                document.removeEventListener('click', requestOnGesture);
                document.removeEventListener('keydown', requestOnGesture);
            };
            document.addEventListener('click', requestOnGesture, { once: true });
            document.addEventListener('keydown', requestOnGesture, { once: true });
        }
    }

    let swRegistration = null;
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('sw.js').then((reg) => {
            swRegistration = reg;
        }).catch(() => {});

        navigator.serviceWorker.addEventListener('message', (event) => {
            const msg = event.data;
            if (!msg || msg.type !== 'orbit_notif_action' || !msg.taskId) return;
            const taskId = Number(msg.taskId);
            if (!Number.isFinite(taskId) || taskId <= 0) return;
            const toastEl = document.querySelector(`.orbit-reminder-card[data-task-id="${taskId}"]`);
            if (msg.action === 'snooze_5') {
                snoozeReminder(taskId, 5, toastEl);
            } else if (msg.action === 'snooze_10') {
                snoozeReminder(taskId, 10, toastEl);
            } else if (msg.action === 'dismiss') {
                dismissReminder(taskId, toastEl);
            }
        });
    }

    window.orbitTestChime = (tone = null) => playChime(true, tone);

    // Trigger native browser / device notification (prefers Service Worker for OS Action Center + Snooze actions)
    async function triggerDesktopNotification(task, isAlarm = false) {
        if (!('Notification' in window) || Notification.permission !== 'granted') return false;

        const dueLabel = task.due_time ? `Due at ${task.due_time.substring(0, 5)}` : 'Due now';
        const title = isAlarm ? `⏰ Alarm: ${task.title}` : `Orbit Reminder: ${task.title}`;
        const options = {
            body: `${dueLabel} • Priority: ${(task.priority || 'medium').toUpperCase()}`,
            icon: 'assets/icons/icon-192.png',
            tag: `orbit-task-${task.id}`,
            silent: true,
            requireInteraction: isAlarm,
            data: { taskId: task.id }
        };

        try {
            if (swRegistration && typeof swRegistration.showNotification === 'function') {
                try {
                    await swRegistration.showNotification(title, {
                        ...options,
                        actions: [
                            { action: 'snooze_5', title: '+5 min' },
                            { action: 'snooze_10', title: '+10 min' },
                            { action: 'dismiss', title: 'Dismiss' }
                        ]
                    });
                    return true;
                } catch (actionErr) {
                    await swRegistration.showNotification(title, options);
                    return true;
                }
            }
            const notif = new Notification(title, options);
            notif.onclick = function () {
                window.focus();
                this.close();
            };
            return true;
        } catch (e) {
            console.warn('[Orbit Reminders] Notification failed:', e);
            return false;
        }
    }

    window.orbitRequestAndTestNotification = async function () {
        if (!('Notification' in window)) {
            return { ok: false, reason: 'unsupported' };
        }
        let perm = Notification.permission;
        if (perm === 'default') {
            perm = await Notification.requestPermission();
        }
        if (perm !== 'granted') {
            return { ok: false, reason: perm };
        }
        playChime();
        const sent = await triggerDesktopNotification({
            id: 'test-' + Date.now(),
            title: 'Desktop notifications are active!',
            priority: 'medium',
            due_time: ''
        });
        return { ok: sent, reason: perm };
    };

    // Ensure floating toast container exists in DOM
    function getOrCreateContainer() {
        let container = document.getElementById('orbit-reminder-toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'orbit-reminder-toast-container';
            container.style.cssText = `
                position: fixed;
                bottom: 24px;
                right: 24px;
                z-index: 1080;
                display: flex;
                flex-direction: column;
                gap: 12px;
                max-width: 380px;
                width: calc(100vw - 32px);
                pointer-events: none;
            `;
            document.body.appendChild(container);
        }
        return container;
    }

    // Render interactive in-app alert card
    function showInAppAlert(task) {
        const container = getOrCreateContainer();

        const toast = document.createElement('div');
        toast.id = `orbit-alert-${task.id}`;
        toast.dataset.taskId = String(task.id);
        toast.className = 'orbit-reminder-card shadow-lg';
        toast.style.cssText = `
            pointer-events: auto;
            background: rgba(18, 22, 37, 0.92);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border: 1px solid rgba(99, 102, 241, 0.35);
            border-radius: 12px;
            padding: 14px 16px;
            color: #f1f5f9;
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.45), 0 0 20px rgba(99, 102, 241, 0.25);
            animation: orbitSlideIn 0.35s cubic-bezier(0.16, 1, 0.3, 1) forwards;
            font-family: inherit;
        `;

        const dueLabel = task.due_time ? task.due_time.substring(0, 5) : 'Now';

        toast.innerHTML = `
            <div style="display: flex; align-items: flex-start; gap: 12px;">
                <div style="
                    width: 36px;
                    height: 36px;
                    border-radius: 10px;
                    background: rgba(99, 102, 241, 0.2);
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    color: #818cf8;
                    flex-shrink: 0;
                    font-size: 18px;
                ">
                    <i class="bi bi-bell-fill"></i>
                </div>
                <div style="flex-grow: 1; min-width: 0;">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 2px;">
                        <span style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; font-weight: 700; color: #818cf8;">
                            Task Reminder
                        </span>
                        <span style="font-size: 11px; color: #94a3b8;">${dueLabel}</span>
                    </div>
                    <div style="font-weight: 600; font-size: 14px; margin-bottom: 4px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                        ${escapeHtml(task.title)}
                    </div>
                    ${task.category_name ? `<span style="display: inline-block; font-size: 11px; padding: 1px 8px; border-radius: 9999px; background: rgba(255,255,255,0.08); color: #cbd5e1; margin-bottom: 10px;">${escapeHtml(task.category_name)}</span>` : ''}
                    
                    <div style="display: flex; gap: 6px; margin-top: 8px;">
                        <button type="button" class="orbit-dismiss-btn" style="
                            flex: 1;
                            background: rgba(99, 102, 241, 0.9);
                            color: white;
                            border: none;
                            padding: 6px 10px;
                            border-radius: 6px;
                            font-size: 12px;
                            font-weight: 600;
                            cursor: pointer;
                        ">Dismiss</button>
                        <button type="button" class="orbit-snooze-5-btn" style="
                            background: rgba(255, 255, 255, 0.08);
                            color: #cbd5e1;
                            border: 1px solid rgba(255, 255, 255, 0.12);
                            padding: 6px 10px;
                            border-radius: 6px;
                            font-size: 12px;
                            cursor: pointer;
                        ">+5m</button>
                        <button type="button" class="orbit-snooze-15-btn" style="
                            background: rgba(255, 255, 255, 0.08);
                            color: #cbd5e1;
                            border: 1px solid rgba(255, 255, 255, 0.12);
                            padding: 6px 10px;
                            border-radius: 6px;
                            font-size: 12px;
                            cursor: pointer;
                        ">+15m</button>
                    </div>
                </div>
            </div>
        `;

        container.appendChild(toast);

        // Bind Dismiss Action
        toast.querySelector('.orbit-dismiss-btn').addEventListener('click', () => {
            dismissReminder(task.id, toast);
        });

        // Bind Snooze 5m
        toast.querySelector('.orbit-snooze-5-btn').addEventListener('click', () => {
            snoozeReminder(task.id, 5, toast);
        });

        // Bind Snooze 15m
        toast.querySelector('.orbit-snooze-15-btn').addEventListener('click', () => {
            snoozeReminder(task.id, 15, toast);
        });
    }

    function getCsrfHeaders() {
        const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
        return {
            'Content-Type': 'application/json',
            'X-CSRF-Token': token
        };
    }

    // Dismiss reminder: inform backend and remove card
    async function dismissReminder(taskId, toastEl) {
        stopAlarmLoop(taskId);
        animateOutToast(toastEl, () => activeAlerts.delete(taskId));
        try {
            await fetch('api/tasks.php', {
                method: 'POST',
                headers: getCsrfHeaders(),
                body: JSON.stringify({ action: 'reminder_sent', task_id: taskId })
            });
        } catch (err) {
            console.error('[Orbit Reminders] Failed to mark reminder sent:', err);
        }
    }

    // Snooze reminder: inform backend to reschedule and remove card
    async function snoozeReminder(taskId, minutes, toastEl) {
        stopAlarmLoop(taskId);
        animateOutToast(toastEl, () => activeAlerts.delete(taskId));
        try {
            await fetch('api/tasks.php', {
                method: 'POST',
                headers: getCsrfHeaders(),
                body: JSON.stringify({ action: 'snooze', task_id: taskId, minutes: minutes })
            });
        } catch (err) {
            console.error('[Orbit Reminders] Failed to snooze task:', err);
        }
    }

    function animateOutToast(toastEl, callback) {
        if (!toastEl) {
            if (typeof callback === 'function') callback();
            return;
        }
        toastEl.style.transition = 'all 0.25s ease-in';
        toastEl.style.opacity = '0';
        toastEl.style.transform = 'translateY(12px) scale(0.95)';
        setTimeout(() => {
            if (toastEl.parentNode) toastEl.parentNode.removeChild(toastEl);
            if (typeof callback === 'function') callback();
        }, 260);
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    let isCheckingReminders = false;

    // Poll backend for due reminders
    async function checkReminders() {
        if (isCheckingReminders) return;
        isCheckingReminders = true;
        try {
            const res = await fetch('api/tasks.php?action=get_reminders');
            if (!res.ok) return;

            const data = await res.json();
            if (data.success && Array.isArray(data.reminders)) {
                let soundPlayed = false;

                data.reminders.forEach(task => {
                    const taskId = parseInt(task.id, 10);
                    if (!activeAlerts.has(taskId)) {
                        activeAlerts.add(taskId);
                        const alarmOn = isAlarmTask(taskId);

                        if (alarmOn) {
                            startAlarmLoop(taskId);
                        } else if (!soundPlayed) {
                            playChime();
                            soundPlayed = true;
                        }

                        triggerDesktopNotification(task, alarmOn);
                        showInAppAlert(task);
                    }
                });
            }
        } catch (err) {
            // Silently ignore network dropouts during background polling
        } finally {
            isCheckingReminders = false;
        }
    }

    // Slide-in CSS animation keyframes
    const styleSheet = document.createElement('style');
    styleSheet.textContent = `
        @keyframes orbitSlideIn {
            0% {
                opacity: 0;
                transform: translateY(20px) scale(0.96);
            }
            100% {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }
        .orbit-reminder-card button:hover {
            filter: brightness(1.15);
        }
    `;
    document.head.appendChild(styleSheet);

    window.orbitCheckRemindersNow = checkReminders;

    // Bootstrap engine
    initNotificationPermission();

    // Check immediately on page load
    checkReminders();

    // Poll every 15 seconds while tab is visible (visibilitychange checks immediately on return)
    setInterval(() => {
        if (!document.hidden) checkReminders();
    }, 15000);

    // Check immediately when user re-focuses or switches back to tab
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            checkReminders();
        }
    });
})();
