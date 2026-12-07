/* Üst bar Alpine bileşeni (rozetler, bildirim açılırı, SSE). base.html.twig'den taşındı.
 * Kullanım: x-data="mfbbHeader({badges, badgeUrl, notifUrl, notifDropdownUrl, sseUrl, readAllUrl, readAllCsrf, toastEnabled, msgReadAll, msgFailed})" */
document.addEventListener('alpine:init', function () {
  Alpine.data('mfbbHeader', function (cfg) {
    return Object.assign({
      mobileMenu: false,
      openUser: false,
      openNotifications: false,
      notificationList: [],
      shownNotifIds: [],
      markAllReadLoading: false,
      async refreshBadges() {
        try {
          const d = await (await fetch(this.badgeUrl)).json();
          if (d.notifications !== undefined) this.badges.notifications = d.notifications;
          if (d.messages !== undefined) this.badges.messages = d.messages;
        } catch (e) {}
      },
      handleSseNotification(detail) {
        const list = (detail && detail.notifications) ? detail.notifications : [];
        list.forEach(n => {
          if (this.shownNotifIds.includes(n.id)) return;
          this.shownNotifIds.push(n.id);
          if (n.type === 'message') this.badges.messages = (this.badges.messages || 0) + 1;
          else this.badges.notifications = (this.badges.notifications || 0) + 1;
          if (this.toastEnabled && typeof window.MegaforBBPushNotification === 'function') window.MegaforBBPushNotification(n);
        });
        if (list.length) this.loadNotificationDropdown();
      },
      async loadNotificationDropdown() {
        try {
          const d = await (await fetch(this.notifDropdownUrl)).json();
          this.notificationList = d.notifications || [];
        } catch (e) { this.notificationList = []; }
      },
      async markAllNotificationsRead() {
        if (this.badges.notifications === 0 || this.markAllReadLoading) return;
        this.markAllReadLoading = true;
        const fd = new FormData();
        fd.append('_token', this.readAllCsrf);
        try {
          const r = await fetch(this.readAllUrl, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
          const d = await r.json();
          if (d && d.ok) { this.badges.notifications = 0; await this.loadNotificationDropdown(); if (typeof window.mfbbToast === 'function') window.mfbbToast(this.msgReadAll, 'success'); }
        } catch (e) { if (typeof window.mfbbToast === 'function') window.mfbbToast(this.msgFailed, 'error'); }
        this.markAllReadLoading = false;
      },
      init() {
        setInterval(() => this.refreshBadges(), 60000);
        if (this.toastEnabled) {
          setInterval(async () => {
            try {
              const d = await (await fetch(this.notifUrl)).json();
              (d.notifications || []).forEach(n => {
                if (this.shownNotifIds.includes(n.id)) return;
                this.shownNotifIds.push(n.id);
                if (typeof window.MegaforBBPushNotification === 'function') window.MegaforBBPushNotification(n);
              });
            } catch (e) {}
          }, 45000);
        }
        if (this.sseUrl && typeof EventSource !== 'undefined') {
          let es = null;
          const startSSE = () => {
            if (document.hidden) return; // gizli sekme PHP-FPM worker'ı bağlamasın
            if (es) { try { es.close(); } catch (e) {} }
            es = new EventSource(this.sseUrl);
            const cur = es;
            es.addEventListener('notification', (e) => {
              try { window.dispatchEvent(new CustomEvent('mfbb-sse-notification', { detail: JSON.parse(e.data) })); } catch (err) {}
            });
            cur.onerror = () => { cur.close(); if (es === cur) { es = null; setTimeout(() => { if (!es) startSSE(); }, 5000); } };
          };
          document.addEventListener('visibilitychange', () => {
            if (document.hidden) { if (es) { try { es.close(); } catch (e) {} es = null; } }
            else if (!es) startSSE();
          });
          startSSE();
        }
      }
    }, cfg);
  });
});
