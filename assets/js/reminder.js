/**
 * Orbit - Smart Reminder & Alarm Engine
 * Handles background polling, Web Audio chimes, browser desktop notifications,
 * and interactive glassmorphic snooze/dismiss alerts.
 */

(function () {
    'use strict';

    // Track active task IDs currently shown to avoid duplicate popups
    const activeAlerts = new Set();
    let audioCtx = null;

    // Initialize Web Audio Context lazily on user interaction
    function getAudioContext() {
        if (!audioCtx) {
            const AudioContextClass = window.AudioContext || window.webkitAudioContext;
            if (AudioContextClass) {
                audioCtx = new AudioContextClass();
            }
        }
        if (audioCtx && audioCtx.state === 'suspended') {
            audioCtx.resume();
        }
        return audioCtx;
    }

    // Play a gentle two-tone chime (D5 -> A5)
    function playChime() {
        try {
            const ctx = getAudioContext();
            if (!ctx) return;

            const now = ctx.currentTime;
            
            // First note (587.33 Hz - D5)
            const osc1 = ctx.createOscillator();
            const gain1 = ctx.createGain();
            osc1.type = 'sine';
            osc1.frequency.setValueAtTime(587.33, now);
            gain1.gain.setValueAtTime(0, now);
            gain1.gain.linearRampToValueAtTime(0.2, now + 0.05);
            gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.45);
            osc1.connect(gain1);
            gain1.connect(ctx.destination);
            osc1.start(now);
            osc1.stop(now + 0.5);

            // Second note (880 Hz - A5)
            const osc2 = ctx.createOscillator();
            const gain2 = ctx.createGain();
            osc2.type = 'sine';
            osc2.frequency.setValueAtTime(880, now + 0.18);
            gain2.gain.setValueAtTime(0, now + 0.18);
            gain2.gain.linearRampToValueAtTime(0.25, now + 0.23);
            gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.85);
            osc2.connect(gain2);
            gain2.connect(ctx.destination);
            osc2.start(now + 0.18);
            osc2.stop(now + 0.9);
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

    // Trigger native browser notification
    function triggerDesktopNotification(task) {
        if (!('Notification' in window) || Notification.permission !== 'granted') return;

        try {
            const dueLabel = task.due_time ? `Due at ${task.due_time.substring(0, 5)}` : 'Due now';
            const notif = new Notification(`Orbit Reminder: ${task.title}`, {
                body: `${dueLabel} • Priority: ${task.priority.toUpperCase()}`,
                icon: 'assets/favicon.ico',
                tag: `orbit-task-${task.id}`
            });
            notif.onclick = function () {
                window.focus();
                this.close();
            };
        } catch (e) {
            console.warn('[Orbit Reminders] Notification failed:', e);
        }
    }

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

    // Dismiss reminder: inform backend and remove card
    async function dismissReminder(taskId, toastEl) {
        animateOutToast(toastEl, () => activeAlerts.delete(taskId));
        try {
            await fetch('api/tasks.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'reminder_sent', task_id: taskId })
            });
        } catch (err) {
            console.error('[Orbit Reminders] Failed to mark reminder sent:', err);
        }
    }

    // Snooze reminder: inform backend to reschedule and remove card
    async function snoozeReminder(taskId, minutes, toastEl) {
        animateOutToast(toastEl, () => activeAlerts.delete(taskId));
        try {
            await fetch('api/tasks.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'snooze', task_id: taskId, minutes: minutes })
            });
        } catch (err) {
            console.error('[Orbit Reminders] Failed to snooze task:', err);
        }
    }

    function animateOutToast(toastEl, callback) {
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

    // Poll backend for due reminders
    async function checkReminders() {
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

                        if (!soundPlayed) {
                            playChime();
                            soundPlayed = true;
                        }

                        triggerDesktopNotification(task);
                        showInAppAlert(task);
                    }
                });
            }
        } catch (err) {
            // Silently ignore network dropouts during background polling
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

    // Bootstrap engine
    initNotificationPermission();

    // Check immediately on page load
    checkReminders();

    // Poll every 30 seconds
    setInterval(checkReminders, 30000);

    // Check immediately when user re-focuses or switches back to tab
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            checkReminders();
        }
    });
})();
