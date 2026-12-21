</div>

<footer>© 2026 9sty.com — جميع الحقوق محفوظة</footer>

<!-- Mobile Sticky Bottom Promo Bar (<= 768px only, dismissible) -->
<div id="jb-mobile-sticky" class="jb-mobile-sticky" aria-label="عرض مميز"></div>

<script>
/**
 * Async banner loader with placement-aware click tracking.
 * Every click encodes: p (product_id), art (post_id), pl (placement), u (page path).
 */
document.addEventListener('DOMContentLoaded', function () {
    fetch('/banners-api.php')
        .then(function (res) { return res.json(); })
        .then(function (products) {
            if (!products || !products.length) {
                document.querySelectorAll('.jb-slot').forEach(function (el) { el.remove(); });
                return;
            }
            products.sort(function () { return Math.random() - 0.5; });
            window.jbProducts = products;
            fillFeaturedSlots(products);
            fillFeedSlots(products);
            fillSidebarSlots(products);
            fillInlineSlots(products);
            fillMobileSticky(products);
        })
        .catch(function (err) {
            console.error('jb banners failed to load:', err);
            document.querySelectorAll('.jb-slot').forEach(function (el) { el.remove(); });
        });

    function escapeAttr(val) {
        return String(val == null ? '' : val)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function pickProduct(products, i) {
        return products[i % products.length];
    }

    function discountPct(p) {
        var price = parseFloat(p.price);
        var oldPrice = parseFloat(p.promo_price);
        if (price > 0 && oldPrice > price) {
            return Math.round(((oldPrice - price) / oldPrice) * 100);
        }
        return 0;
    }

    function priceHtml(p) {
        if (!p.price) return '';
        var promo = p.promo_price ? '<s>' + escapeAttr(p.promo_price) + ' MAD</s> ' : '';
        return promo + escapeAttr(p.price) + ' MAD';
    }

    function ctaLabel(p) {
        if (p.price && parseFloat(p.price) > 0) return 'اطلب الآن ←';
        return 'اكتشف العرض ←';
    }

    function trackUrl(productId, postId, placement) {
        var data = {
            p: productId,
            art: postId || '',
            pl: placement || 'unknown',
            u: (window.location && window.location.pathname) ? window.location.pathname : '/'
        };
        var jsonStr = JSON.stringify(data);
        var encoded = btoa(unescape(encodeURIComponent(jsonStr)))
            .replace(/\+/g, '-')
            .replace(/\//g, '_')
            .replace(/=+$/, '');
        return '/go/JBpid' + encoded;
    }

    function fillFeaturedSlots(products) {
        var slots = document.querySelectorAll('[data-jb-featured-slot]:not(.jb-loaded)');
        if (!slots.length) return;
        slots.forEach(function (slot, i) {
            var placement = slot.getAttribute('data-jb-placement') || 'featured';
            var postContainer = slot.closest('.single-post-container');
            var postId = postContainer ? (postContainer.getAttribute('data-post-id') || '') : (document.body.getAttribute('data-post-id') || '');
            var p = pickProduct(products, i);
            var pct = discountPct(p);
            var badgeText = p.tag || (p.price ? 'عرض مميز' : 'موصى به');
            var saveBadge = pct > 0 ? '<span class="jb-feat-save">تخفيض -' + pct + '%</span>' : '';
            var priceBlock = p.price ? '<div class="jb-feat-price">' + priceHtml(p) + '</div>' : '';

            slot.innerHTML =
                '<a href="' + trackUrl(p.id, postId, placement) + '" target="_blank" rel="nofollow sponsored" data-product-id="' + escapeAttr(p.id) + '" data-placement="' + escapeAttr(placement) + '">' +
                '  <div class="jb-feat-img">' +
                '    <img src="' + escapeAttr(p.image) + '" alt="' + escapeAttr(p.name) + '" loading="lazy" onerror="this.onerror=null; this.src=\'https://cdn.9sty.com/uploads/no-images-news.webp\';">' +
                '  </div>' +
                '  <div class="jb-feat-body">' +
                '    <div class="jb-feat-top"><span class="jb-feat-tag">★ ' + escapeAttr(badgeText) + '</span>' + saveBadge + '</div>' +
                '    <h4>' + escapeAttr(p.name) + '</h4>' +
                '    ' + priceBlock +
                '  </div>' +
                '  <span class="jb-cta-btn">' + ctaLabel(p) + '</span>' +
                '</a>';
            slot.classList.add('jb-loaded');
        });
    }
    window.fillFeaturedSlots = fillFeaturedSlots;

    function fillFeedSlots(products) {
        var slots = document.querySelectorAll('.feed [data-jb-slot]:not(.jb-loaded)');
        if (!slots.length) return;
        slots.forEach(function (slot) {
            var slotIndex = parseInt(slot.getAttribute('data-jb-slot'), 10) || 0;
            var placement = slot.getAttribute('data-jb-placement') || 'home_feed';
            var p = pickProduct(products, slotIndex + 1);
            var pct = discountPct(p);
            slot.classList.add('sponsored');

            var badgeText = p.tag || (p.price ? 'عرض مميز' : 'إعلان');
            var discHtml = pct > 0 ? '<span class="discount-badge">-' + pct + '%</span>' : '';

            slot.innerHTML =
                '<a href="' + trackUrl(p.id, '', placement) + '" target="_blank" rel="nofollow sponsored" data-product-id="' + escapeAttr(p.id) + '" data-placement="' + escapeAttr(placement) + '">' +
                '  <div class="thumb">' +
                '    <img src="' + escapeAttr(p.image) + '" alt="' + escapeAttr(p.name) + '" loading="lazy" onerror="this.onerror=null; this.src=\'https://cdn.9sty.com/uploads/no-images-news.webp\';">' +
                '    <span class="badge sponsored-badge">' + escapeAttr(badgeText) + '</span>' +
                '    ' + discHtml +
                '  </div>' +
                '  <div class="post-body">' +
                '    <h3>' + escapeAttr(p.name) + '</h3>' +
                '    <div class="post-meta">' +
                '      <span class="price">' + priceHtml(p) + '</span>' +
                '      <span class="jb-cta-btn">' + ctaLabel(p) + '</span>' +
                '    </div>' +
                '  </div>' +
                '</a>';
            slot.classList.add('jb-loaded');
        });
    }
    window.fillFeedSlots = fillFeedSlots;

    function fillSidebarSlots(products) {
        var slots = document.querySelectorAll('#jb-sidebar-promos [data-jb-sidebar-slot]:not(.jb-loaded)');
        if (!slots.length) return;
        var postId = document.body.getAttribute('data-post-id') || '';
        slots.forEach(function (slot, i) {
            var placement = slot.getAttribute('data-jb-placement') || 'sidebar';
            var p = pickProduct(products, i + 3);
            slot.innerHTML =
                '<a href="' + trackUrl(p.id, postId, placement) + '" target="_blank" rel="nofollow sponsored" data-product-id="' + escapeAttr(p.id) + '" data-placement="' + escapeAttr(placement) + '" style="display:flex;gap:10px;width:100%;align-items:center;">' +
                '  <img src="' + escapeAttr(p.image) + '" alt="' + escapeAttr(p.name) + '" loading="lazy" onerror="this.onerror=null; this.src=\'https://cdn.9sty.com/uploads/no-images-news.webp\';">' +
                '  <div style="min-width:0;flex:1;">' +
                '    <h4>' + escapeAttr(p.name) + '</h4>' +
                '    <span class="price">' + priceHtml(p) + '</span>' +
                '    <span class="sb-promo-cta">' + ctaLabel(p) + '</span>' +
                '  </div>' +
                '</a>';
            slot.classList.add('jb-loaded');
        });
    }

    function fillInlineSlots(products) {
        var slots = document.querySelectorAll('[data-jb-inline-slot]:not(.jb-loaded)');
        if (!slots.length) return;
        var pool = products.slice().sort(function () { return Math.random() - 0.5; });
        slots.forEach(function (slot, i) {
            var postContainer = slot.closest('.single-post-container');
            var postId = postContainer ? (postContainer.getAttribute('data-post-id') || '') : (document.body.getAttribute('data-post-id') || '');
            var placement = slot.getAttribute('data-jb-placement') || 'article_inline';
            var p = pool[i % pool.length];
            var tagText = p.tag || (p.price ? 'عرض مميز' : 'موصى به');
            var priceDisplay = p.price ? '<span class="price">' + priceHtml(p) + '</span>' : '';

            slot.innerHTML =
                '<a href="' + trackUrl(p.id, postId, placement) + '" target="_blank" rel="nofollow sponsored" data-product-id="' + escapeAttr(p.id) + '" data-placement="' + escapeAttr(placement) + '">' +
                '  <img src="' + escapeAttr(p.image) + '" alt="' + escapeAttr(p.name) + '" loading="lazy" onerror="this.onerror=null; this.src=\'https://cdn.9sty.com/uploads/no-images-news.webp\';">' +
                '  <div class="body">' +
                '    <span class="tag">★ ' + escapeAttr(tagText) + '</span>' +
                '    <h4>' + escapeAttr(p.name) + '</h4>' +
                '    ' + priceDisplay +
                '  </div>' +
                '  <span class="jb-cta-btn">' + ctaLabel(p) + '</span>' +
                '</a>';
            slot.classList.add('jb-loaded');
        });
    }
    window.fillInlineSlots = fillInlineSlots;

    function fillMobileSticky(products) {
        var bar = document.getElementById('jb-mobile-sticky');
        if (!bar) return;
        try {
            if (sessionStorage.getItem('jb_sticky_closed') === '1') return;
        } catch (e) {}
        var postId = document.body.getAttribute('data-post-id') || '';
        var p = pickProduct(products, 2);
        bar.innerHTML =
            '<button type="button" class="jb-mobile-sticky-close" id="jb-sticky-close" aria-label="إغلاق">×</button>' +
            '<a class="jb-mobile-sticky-link" href="' + trackUrl(p.id, postId, 'mobile_sticky') + '" target="_blank" rel="nofollow sponsored" data-product-id="' + escapeAttr(p.id) + '" data-placement="mobile_sticky">' +
            '  <img src="' + escapeAttr(p.image) + '" alt="' + escapeAttr(p.name) + '" onerror="this.onerror=null; this.src=\'https://cdn.9sty.com/uploads/no-images-news.webp\';">' +
            '  <div class="jb-mobile-sticky-info">' +
            '    <strong>' + escapeAttr(p.name) + '</strong>' +
            '    <span>' + priceHtml(p) + '</span>' +
            '  </div>' +
            '  <span class="jb-cta-btn" style="padding:7px 11px;font-size:11.5px;">اطلب الآن</span>' +
            '</a>';
        bar.classList.add('jb-sticky-open');
        var closeBtn = document.getElementById('jb-sticky-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                bar.classList.remove('jb-sticky-open');
                try { sessionStorage.setItem('jb_sticky_closed', '1'); } catch (e) {}
            });
        }
    }
});
</script>

<!-- Browser Push Notification Subscribe Prompt -->
<div id="push-subscribe-box" style="display:none;position:fixed;bottom:20px;right:20px;z-index:9999;max-width:340px;width:calc(100% - 28px);background:var(--white,#fff);color:var(--ink,#1B3651);border:1px solid var(--line,#C2D7DE);border-right:4px solid var(--accent,#1B3651);border-radius:12px;padding:16px;box-shadow:0 12px 30px rgba(0,0,0,.18);font-family:'Cairo','Outfit',sans-serif;">
  <div style="display:flex;align-items:flex-start;gap:12px;">
    <div style="width:38px;height:38px;border-radius:10px;background:var(--panel,#E5ECF0);color:var(--accent,#1B3651);display:grid;place-items:center;flex-shrink:0;">
      <i data-lucide="bell-ring"></i>
    </div>
    <div style="flex:1;">
      <div style="font-weight:800;font-size:14px;line-height:1.5;margin-bottom:4px;">هل ترغب في تلقي تنبيهات عن آخر الأخبار؟</div>
      <div style="font-size:12px;color:var(--ink-soft,#494949);margin-bottom:12px;">اشترك ليصلك إشعار فوري عند نشر أي خبر جديد.</div>
      <div style="display:flex;gap:8px;">
        <button type="button" id="push-allow-btn" style="flex:1;background:var(--accent,#1B3651);color:var(--btn-text,#fff);border:none;border-radius:8px;padding:8px 12px;font-family:inherit;font-size:12.5px;font-weight:700;cursor:pointer;">نعم، فعّل</button>
        <button type="button" id="push-later-btn" style="background:var(--panel,#E5ECF0);color:var(--ink-soft,#494949);border:none;border-radius:8px;padding:8px 12px;font-family:inherit;font-size:12.5px;font-weight:600;cursor:pointer;">لاحقاً</button>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  if (!('Notification' in window)) return;

  function urlBase64ToUint8Array(base64String) {
    var padding = '='.repeat((4 - base64String.length % 4) % 4);
    var base64 = (base64String + padding).replace(/\-/g, '+').replace(/_/g, '/');
    var rawData = window.atob(base64);
    var outputArray = new Uint8Array(rawData.length);
    for (var i = 0; i < rawData.length; ++i) outputArray[i] = rawData.charCodeAt(i);
    return outputArray;
  }

  function registerAndSubscribe() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;
    navigator.serviceWorker.register('/sw.js').then(function (reg) {
      return fetch('/push-api.php?action=vapid_public_key')
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d.success || !d.publicKey) return null;
          return reg.pushManager.getSubscription().then(function (sub) {
            if (sub) return sub;
            return reg.pushManager.subscribe({
              userVisibleOnly: true,
              applicationServerKey: urlBase64ToUint8Array(d.publicKey)
            });
          });
        });
    }).then(function (sub) {
      if (!sub) return;
      return fetch('/push-api.php?action=subscribe', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(sub.toJSON())
      });
    }).catch(function () {});
  }

  // Fallback live check for open/revisited tabs when permission is granted
  function checkLatestPostNotification() {
    if (Notification.permission !== 'granted') return;
    fetch('/push-api.php?action=latest', { cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.success || !d.post) return;
        var lastSeenId = parseInt(localStorage.getItem('9sty_last_notif_post_id') || '0', 10);
        if (lastSeenId === 0) {
          localStorage.setItem('9sty_last_notif_post_id', String(d.post.id));
          return;
        }
        if (d.post.id > lastSeenId) {
          localStorage.setItem('9sty_last_notif_post_id', String(d.post.id));
          var notif = new Notification('خبر جديد — أخبار المغرب', {
            body: d.post.title,
            icon: d.post.icon,
            dir: 'rtl',
            lang: 'ar'
          });
          notif.onclick = function () { window.focus(); window.location.href = d.post.url; };
        }
      }).catch(function () {});
  }

  document.addEventListener('DOMContentLoaded', function () {
    var box = document.getElementById('push-subscribe-box');
    var allowBtn = document.getElementById('push-allow-btn');
    var laterBtn = document.getElementById('push-later-btn');

    if (Notification.permission === 'granted') {
      registerAndSubscribe();
      checkLatestPostNotification();
      setInterval(function () {
        if (document.visibilityState === 'visible') checkLatestPostNotification();
      }, 60000);
      return;
    }

    if (Notification.permission === 'default' && !localStorage.getItem('9sty_notif_prompted') && box) {
      setTimeout(function () {
        box.style.display = 'block';
        if (window.refreshIcons) window.refreshIcons();
      }, 1500);
    }

    if (laterBtn) {
      laterBtn.addEventListener('click', function () {
        localStorage.setItem('9sty_notif_prompted', 'dismissed');
        box.style.display = 'none';
      });
    }

    if (allowBtn) {
      allowBtn.addEventListener('click', function () {
        Notification.requestPermission().then(function (perm) {
          localStorage.setItem('9sty_notif_prompted', perm);
          box.style.display = 'none';
          if (perm === 'granted') {
            registerAndSubscribe();
            checkLatestPostNotification();
          }
        });
      });
    }
  });
})();
</script>

</body>
</html>
