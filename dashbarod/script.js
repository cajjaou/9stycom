/* ============ PAGINATION HELPER ============ */
function renderPagination(pg) {
  if (!pg || pg.total_pages <= 1) return '';

  const { page, total_pages } = pg;
  const start = Math.max(1, page - 2);
  const end = Math.min(total_pages, page + 2);

  let html = '<div class="pagination">';

  // Prev (RTL → يمين)
  html += `<button class="pg-btn" data-page="${page - 1}" ${page <= 1 ? 'disabled' : ''}>
                 <i data-lucide="chevron-right"></i>
               </button>`;

  if (start > 1) {
    html += `<button class="pg-btn" data-page="1">1</button>`;
    if (start > 2) html += `<span class="pg-dots">…</span>`;
  }

  for (let i = start; i <= end; i++) {
    html += `<button class="pg-btn ${i === page ? 'active' : ''}" data-page="${i}">${i}</button>`;
  }

  if (end < total_pages) {
    if (end < total_pages - 1) html += `<span class="pg-dots">…</span>`;
    html += `<button class="pg-btn" data-page="${total_pages}">${total_pages}</button>`;
  }

  // Next (RTL → يسار)
  html += `<button class="pg-btn" data-page="${page + 1}" ${page >= total_pages ? 'disabled' : ''}>
                 <i data-lucide="chevron-left"></i>
               </button>`;

  html += '</div>';
  return html;
}

function bindPagination(container, handler) {
  container.querySelectorAll('.pg-btn[data-page]').forEach(btn => {
    btn.addEventListener('click', () => {
      if (btn.disabled) return;
      handler(parseInt(btn.dataset.page, 10));
    });
  });
}
// ---------- Utilities ----------
function escapeHTML(str) {
  if (!str) return '';
  return String(str).replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[m]);
}
function escapeJS(str) {
  if (!str) return '';
  return String(str).replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '\\"').replace(/\r/g, '\\r').replace(/\n/g, '\\n');
}
function refreshIcons() {
  if (window.lucide) lucide.createIcons({ attrs: { 'stroke-width': 2 } });
}

function showToast(message, type = 'success') {
  var box = document.getElementById('toast-box');
  var icon = type === 'success' ? 'check-circle-2' : type === 'error' ? 'alert-circle' : 'info';
  var toast = document.createElement('div');
  toast.className = 'toast ' + type;
  toast.innerHTML = `
        <span class="toast-icon"><i data-lucide="${icon}"></i></span>
        <span class="toast-text">${escapeHTML(message)}</span>
      `;
  box.appendChild(toast);
  refreshIcons();
  setTimeout(() => {
    toast.style.opacity = '0';
    toast.style.transform = 'translateX(-20px)';
    toast.style.transition = 'all .3s';
    setTimeout(() => toast.remove(), 300);
  }, 3800);
}

function openModal(name) {
  var m = document.getElementById('modal-' + name);
  if (m) { m.classList.add('show'); refreshIcons(); }
}
function closeModal(name) {
  var m = document.getElementById('modal-' + name);
  if (m) m.classList.remove('show');
}
document.querySelectorAll('.modal-backdrop').forEach(bd => {
  bd.addEventListener('click', e => {
    if (e.target === bd) bd.classList.remove('show');
  });
});

// ---------- Theme ----------
function applyTheme() {
  var dark = localStorage.getItem('admin-dark') === 'true';
  document.documentElement.classList.toggle('dark-mode', dark);
  var btn = document.getElementById('theme-toggle-btn');
  if (btn) {
    btn.innerHTML = dark
      ? '<i data-lucide="sun"></i><span>الوضع الفاتح</span>'
      : '<i data-lucide="moon"></i><span>الوضع الداكن</span>';
    refreshIcons();
  }
  if (typeof refreshAnalyticsChartsTheme === 'function') {
    refreshAnalyticsChartsTheme();
  }
}
function toggleTheme() {
  var dark = document.documentElement.classList.toggle('dark-mode');
  localStorage.setItem('admin-dark', dark);
  applyTheme();
}

// ---------- Mobile sidebar ----------
function openMobileMenu() {
  document.getElementById('sidebar').classList.add('mobile-open');
  document.getElementById('mobile-overlay').classList.add('show');
}
function closeMobileMenu() {
  document.getElementById('sidebar').classList.remove('mobile-open');
  document.getElementById('mobile-overlay').classList.remove('show');
}

// ---------- Data cache ----------
var categoriesList = [];
function fetchCategoriesData() {
  fetch('api.php?action=list_categories')
    .then(r => r.json())
    .then(d => { if (d.success) categoriesList = d.categories; })
    .catch(() => { });
}

// ---------- Router ----------
var SECTION_META = {
  overview: { title: 'لوحة القيادة', subtitle: 'ملخص اليوم، الزوار الحقيقيون، البوتات، والمحتوى' },
  analytics: { title: 'التحليلات والإحصائيات', subtitle: 'زوار كل يوم، زيارات المقالات والشورتس والبنرات (مفلترة من البوتات)' },
  bots: { title: 'حماية البوتات (Firewall)', subtitle: 'مراقبة البوتات التي دخلت للموقع ومنع البوتات الخبيثة تلقائياً' },
  posts: { title: 'إدارة الأخبار والمقالات', subtitle: 'إضافة وتعديل وحذف المقالات' },
  shortposts: { title: 'المنشورات القصيرة (Short Posts)', subtitle: 'إدارة المنشورات السريعة، الصور، والروابط برمز كود' },
  socialposts: { title: 'منشورات فيسبوك وإنستغرام', subtitle: 'إنشاء وجدولة ونشر المنشورات على صفحات فيسبوك وحسابات إنستغرام' },
  categories: { title: 'الأقسام', subtitle: 'تنظيم تصنيفات الموقع' },
  adsense: { title: 'إعلانات أدسنس', subtitle: 'إدارة مساحات Google AdSense' },
  banners: { title: 'البنرات المخصصة', subtitle: 'إدارة الإعلانات المخصصة' },
  comments: { title: 'التعليقات', subtitle: 'مراجعة تعليقات القراء' },
  subscribers: { title: 'المشتركون والبريد', subtitle: 'إدارة مشتركي النشرة البريدية وحالة الإرسال' },
  users: { title: 'المستخدمون', subtitle: 'صلاحيات الوصول للوحة' },
  shortlinks: { title: 'الروابط المختصرة', subtitle: 'إدارة الروابط المخصصة' },
  shares: { title: 'تتبع المشاركات (SI)', subtitle: 'عدد المشاركات والزيارات القادمة عبر كل رمز مشاركة' },
  apilogs: { title: 'سجل عمليات API', subtitle: 'مراقبة وتدقيق جميع طلبات التكامل الخارجي (n8n / REST)' },
  settings: { title: 'الإعدادات و APIs', subtitle: 'فصل كامل بين إعدادات الموقع، SEO، التتبع، الـ APIs، والألوان' },
  trash: { title: 'سلة المهملات', subtitle: 'العناصر المحذوفة — استعادتها أو حذفها نهائياً' }
};

var DASH_SECTION_PATHS = {
  overview: '/dashbarod/overview',
  analytics: '/dashbarod/analytics',
  bots: '/dashbarod/bots',
  posts: '/dashbarod/news',
  shortposts: '/dashbarod/posts',
  socialposts: '/dashbarod/social',
  categories: '/dashbarod/categories',
  shares: '/dashbarod/shares',
  shortlinks: '/dashbarod/shortlinks',
  comments: '/dashbarod/comments',
  subscribers: '/dashbarod/subscribers',
  banners: '/dashbarod/banners',
  adsense: '/dashbarod/adsense',
  users: '/dashbarod/users',
  apilogs: '/dashbarod/apilogs',
  trash: '/dashbarod/trash',
  settings: '/dashbarod/settings'
};

function pushDashboardPath(path) {
  try {
    if (window.location.pathname !== path) {
      history.pushState({ dashPath: path }, '', path);
    }
  } catch (e) {}
}

function resolveDashboardRoute(pathname) {
  var clean = (pathname || '').replace(/\/+$/, '');
  var m;
  if ((m = clean.match(/^\/dashbarod\/news\/create$/i))) return { type: 'post_editor', id: null };
  if ((m = clean.match(/^\/dashbarod\/news\/edit\/(\d+)$/i))) return { type: 'post_editor', id: m[1] };
  if ((m = clean.match(/^\/dashbarod\/posts\/create$/i))) return { type: 'short_editor', id: null };
  if ((m = clean.match(/^\/dashbarod\/posts\/edit\/(\d+)$/i))) return { type: 'short_editor', id: m[1] };
  if ((m = clean.match(/^\/dashbarod\/social\/create$/i))) return { type: 'social_editor', id: null };
  if ((m = clean.match(/^\/dashbarod\/social\/edit\/(\d+)$/i))) return { type: 'social_editor', id: m[1] };

  for (var key in DASH_SECTION_PATHS) {
    if (DASH_SECTION_PATHS[key].toLowerCase() === clean.toLowerCase()) {
      return { type: 'section', name: key };
    }
  }
  return null;
}

function navigateFromCurrentUrl() {
  var route = resolveDashboardRoute(window.location.pathname);
  if (route) {
    if (route.type === 'post_editor') {
      loadPostEditor(route.id, false);
    } else if (route.type === 'short_editor') {
      loadShortPostEditor(route.id, false);
    } else if (route.type === 'social_editor') {
      loadSocialPostEditor(route.id, false);
    } else if (route.type === 'section') {
      loadSection(route.name, false);
    }
    return true;
  }
  return false;
}

function toggleSidebarGroup(btn) {
  var section = btn ? btn.closest('.sidebar-section') : null;
  if (!section) return;
  var willOpen = !section.classList.contains('open');
  document.querySelectorAll('.sidebar-section[data-group]').forEach(sec => {
    if (sec !== section) sec.classList.remove('open');
  });
  section.classList.toggle('open', willOpen);
}

function syncActiveSidebarGroup(activeEl) {
  document.querySelectorAll('.sidebar-section[data-group]').forEach(sec => {
    sec.classList.remove('has-active');
  });
  if (!activeEl) return;
  var parentGroup = activeEl.closest('.sidebar-section[data-group]');
  if (parentGroup) {
    document.querySelectorAll('.sidebar-section[data-group]').forEach(sec => {
      if (sec !== parentGroup) sec.classList.remove('open');
    });
    parentGroup.classList.add('open', 'has-active');
  }
}

function loadSection(name, pushUrl = true) {
  closeMobileMenu();
  document.querySelectorAll('.nav-item').forEach(el => el.classList.remove('active'));
  var menu = document.getElementById('menu-' + name);
  if (menu) menu.classList.add('active');
  syncActiveSidebarGroup(menu);

  if (pushUrl && DASH_SECTION_PATHS[name]) {
    pushDashboardPath(DASH_SECTION_PATHS[name]);
  }

  var meta = SECTION_META[name] || { title: 'لوحة التحكم', subtitle: '' };
  document.getElementById('page-title').textContent = meta.title;
  document.getElementById('page-subtitle').textContent = meta.subtitle;

  var area = document.getElementById('main-content');
  area.innerHTML = `
        <div class="card">
          <div class="loader-shimmer" style="width:40%; margin-bottom:16px;"></div>
          <div class="loader-shimmer" style="margin-bottom:10px;"></div>
          <div class="loader-shimmer" style="margin-bottom:10px;"></div>
          <div class="loader-shimmer" style="width:80%;"></div>
        </div>`;

  switch (name) {
    case 'overview': renderOverview(area); break;
    case 'analytics': renderAnalytics(area); break;
    case 'bots': renderBotsFirewallSection(area); break;
    case 'posts': renderPosts(area); break;
    case 'shortposts': renderShortPosts(area); break;
    case 'socialposts': renderSocialPosts(area); break;
    case 'categories': renderCategories(area); break;
    case 'adsense': renderAdsense(area); break;
    case 'banners': renderBanners(area); break;
    case 'comments': renderComments(area); break;
    case 'subscribers': renderSubscribers(area); break;
    case 'users': renderUsers(area); break;
    case 'shortlinks': renderShortLinks(area); break;
    case 'shares': renderShares(area); break;
    case 'apilogs': renderApiLogs(area); break;
    case 'settings': renderSettings(area); break;
    case 'trash': renderTrash(area); break;
  }
}

// ---------- API Audit Logs ----------
var apiLogsState = { action_type: '', resource: '', search: '' };
function renderApiLogs(container, page = 1) {
  container.innerHTML = `<div class="card"><div class="loader-shimmer" style="height:80px;"></div></div>`;
  const params = new URLSearchParams({
    action: 'list_api_logs',
    page: String(page),
    action_type: apiLogsState.action_type,
    resource: apiLogsState.resource,
    search: apiLogsState.search
  });
  fetch('api.php?' + params.toString())
    .then(r => r.json())
    .then(data => {
      if (!data.success) {
        container.innerHTML = `<div class="error-msg">${escapeHTML(data.message)}</div>`;
        return;
      }
      const stats = data.stats || { total_calls: 0, creates: 0, updates: 0, deletes: 0 };
      const actionBadge = (t) => {
        if (t === 'CREATE') return '<span class="badge active">CREATE</span>';
        if (t === 'UPDATE') return '<span class="badge" style="background:#dbeafe;color:#1d4ed8;">UPDATE</span>';
        if (t === 'DELETE') return '<span class="badge inactive">DELETE</span>';
        return '<span class="badge" style="background:#f1f5f9;color:#475569;">READ</span>';
      };
      let rows = '';
      (data.logs || []).forEach(l => {
        const statusOk = Number(l.status_code) < 400;
        rows += `
          <tr>
            <td style="color:var(--text-muted);font-weight:600;">#${l.id}</td>
            <td><strong>${escapeHTML(l.api_key_name || '—')}</strong></td>
            <td>${actionBadge(l.action_type)}</td>
            <td style="direction:ltr;text-align:right;"><code>${escapeHTML(l.method)} ${escapeHTML(l.endpoint)}</code></td>
            <td>${escapeHTML(l.resource)}${l.record_id ? ' #' + escapeHTML(l.record_id) : ''}</td>
            <td><span class="badge ${statusOk ? 'active' : 'inactive'}">${l.status_code}</span></td>
            <td style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:11.5px;direction:ltr;text-align:right;" title="${escapeHTML(l.payload_summary || '')}">${escapeHTML(l.payload_summary || '—')}</td>
            <td style="font-size:12px;color:var(--text-muted);">${escapeHTML(l.ip_address || '—')}</td>
            <td style="font-size:12px;color:var(--text-muted);">${escapeHTML((l.created_at || '').substring(0, 19))}</td>
          </tr>`;
      });

      const pag = data.pagination || { page: 1, total_pages: 1 };
      let pagHtml = '';
      if (pag.total_pages > 1) {
        pagHtml = `<div style="display:flex;gap:8px;justify-content:center;margin-top:16px;">`;
        for (let p = 1; p <= pag.total_pages; p++) {
          pagHtml += `<button class="btn ${p === pag.page ? '' : 'btn-secondary'}" style="padding:6px 12px;" onclick="renderApiLogs(document.getElementById('main-content'), ${p})">${p}</button>`;
        }
        pagHtml += `</div>`;
      }

      container.innerHTML = `
        <div class="stats-grid" style="margin-bottom:20px;">
          <div class="stat-card">
            <div class="stat-icon" style="background:#ede9fe;color:#7c3aed;"><i data-lucide="activity"></i></div>
            <div class="stat-info"><span class="stat-label">إجمالي الطلبات</span><span class="stat-value">${Number(stats.total_calls || 0).toLocaleString('en')}</span></div>
          </div>
          <div class="stat-card">
            <div class="stat-icon" style="background:#ecfdf5;color:#059669;"><i data-lucide="plus-circle"></i></div>
            <div class="stat-info"><span class="stat-label">عمليات الإنشاء (CREATE)</span><span class="stat-value">${Number(stats.creates || 0).toLocaleString('en')}</span></div>
          </div>
          <div class="stat-card">
            <div class="stat-icon" style="background:#dbeafe;color:#2563eb;"><i data-lucide="edit-3"></i></div>
            <div class="stat-info"><span class="stat-label">عمليات التحديث (UPDATE)</span><span class="stat-value">${Number(stats.updates || 0).toLocaleString('en')}</span></div>
          </div>
          <div class="stat-card">
            <div class="stat-icon" style="background:#fee2e2;color:#dc2626;"><i data-lucide="trash-2"></i></div>
            <div class="stat-info"><span class="stat-label">عمليات الحذف (DELETE)</span><span class="stat-value">${Number(stats.deletes || 0).toLocaleString('en')}</span></div>
          </div>
        </div>
        <div class="card">
          <div class="card-header" style="flex-wrap:wrap;gap:10px;">
            <h2>سجل نشاط API</h2>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <select id="apilog-action-filter" class="form-control" style="width:auto;" onchange="apiLogsState.action_type=this.value;renderApiLogs(document.getElementById('main-content'),1)">
                <option value="">كل العمليات</option>
                <option value="CREATE" ${apiLogsState.action_type === 'CREATE' ? 'selected' : ''}>CREATE</option>
                <option value="READ" ${apiLogsState.action_type === 'READ' ? 'selected' : ''}>READ</option>
                <option value="UPDATE" ${apiLogsState.action_type === 'UPDATE' ? 'selected' : ''}>UPDATE</option>
                <option value="DELETE" ${apiLogsState.action_type === 'DELETE' ? 'selected' : ''}>DELETE</option>
              </select>
              <select id="apilog-resource-filter" class="form-control" style="width:auto;" onchange="apiLogsState.resource=this.value;renderApiLogs(document.getElementById('main-content'),1)">
                <option value="">كل الموارد</option>
                <option value="posts" ${apiLogsState.resource === 'posts' ? 'selected' : ''}>posts</option>
                <option value="categories" ${apiLogsState.resource === 'categories' ? 'selected' : ''}>categories</option>
                <option value="banners" ${apiLogsState.resource === 'banners' ? 'selected' : ''}>banners</option>
                <option value="shortlinks" ${apiLogsState.resource === 'shortlinks' ? 'selected' : ''}>shortlinks</option>
                <option value="comments" ${apiLogsState.resource === 'comments' ? 'selected' : ''}>comments</option>
              </select>
              <a href="/api-docs" target="_blank" class="btn"><i data-lucide="key-round"></i> إدارة المفاتيح والتوثيق</a>
            </div>
          </div>
          <div class="table-responsive">
            <table>
              <thead><tr><th>ID</th><th>المفتاح</th><th>العملية</th><th>المسار</th><th>المورد</th><th>الحالة</th><th>البيانات</th><th>IP</th><th>التاريخ</th></tr></thead>
              <tbody>${rows || `<tr><td colspan="9"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد سجلات API بعد</p></div></td></tr>`}</tbody>
            </table>
          </div>
          ${pagHtml}
        </div>`;
      refreshIcons();
    })
    .catch(() => { container.innerHTML = `<div class="error-msg">تعذّر الاتصال</div>`; });
}

// ---------- Share Referrals (SI) ----------
function renderShares(container, page = 1) {
  container.innerHTML = `<div class="card"><div class="loader-shimmer" style="height:80px;"></div></div>`;
  fetch(`api.php?action=list_shares&page=${page}`)
    .then(r => r.json())
    .then(data => {
      if (!data.success) {
        container.innerHTML = `<div class="error-msg">${escapeHTML(data.message)}</div>`;
        return;
      }
      var stats = data.stats || { total_shares: 0, total_visits: 0, active_sharers: 0, top_platform: '—' };
      var rows = '';
      (data.shares || []).forEach(s => {
        var shareUrl = `https://9sty.com/s/${encodeURIComponent(s.short_code)}?si=${encodeURIComponent(s.si_code)}`;
        rows += `
          <tr>
            <td style="font-weight:600;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${escapeHTML(s.post_title || s.short_code)}">${escapeHTML(s.post_title || ('/s/' + s.short_code))}</td>
            <td><code style="background:var(--brand-50);color:var(--brand-600);padding:2px 8px;border-radius:6px;font-weight:700;">${escapeHTML(s.si_code)}</code></td>
            <td><span class="badge active">${escapeHTML(s.platform || 'share')}</span></td>
            <td style="font-weight:800;color:#2563eb;text-align:center;">${Number(s.visits || 0).toLocaleString('en')}</td>
            <td style="direction:ltr;text-align:right;font-size:12px;"><a href="${shareUrl}" target="_blank" style="color:var(--brand-600);">/s/${escapeHTML(s.short_code)}?si=${escapeHTML(s.si_code)}</a></td>
            <td style="font-size:12px;color:var(--text-muted);">${escapeHTML((s.created_at || '').substring(0, 16))}</td>
            <td style="font-size:12px;color:var(--text-muted);">${escapeHTML((s.last_visit_at || '—').substring(0, 16))}</td>
          </tr>`;
      });

      var pag = data.pagination || { page: 1, total_pages: 1 };
      var pagHtml = '';
      if (pag.total_pages > 1) {
        pagHtml = `<div style="display:flex;gap:8px;justify-content:center;margin-top:16px;">`;
        for (var p = 1; p <= pag.total_pages; p++) {
          pagHtml += `<button class="btn ${p === pag.page ? '' : 'btn-secondary'}" style="padding:6px 12px;" onclick="renderShares(document.getElementById('main-content'), ${p})">${p}</button>`;
        }
        pagHtml += `</div>`;
      }

      container.innerHTML = `
        <div class="stats-grid" style="margin-bottom:20px;">
          <div class="stat-card">
            <div class="stat-icon" style="background:#ede9fe;color:#7c3aed;"><i data-lucide="share-2"></i></div>
            <div class="stat-info"><span class="stat-label">إجمالي المشاركات</span><span class="stat-value">${(stats.total_shares || 0).toLocaleString('en')}</span></div>
          </div>
          <div class="stat-card">
            <div class="stat-icon" style="background:#dbeafe;color:#2563eb;"><i data-lucide="mouse-pointer-click"></i></div>
            <div class="stat-info"><span class="stat-label">الزيارات عبر المشاركة</span><span class="stat-value">${(stats.total_visits || 0).toLocaleString('en')}</span></div>
          </div>
          <div class="stat-card">
            <div class="stat-icon" style="background:#ecfdf5;color:#059669;"><i data-lucide="users"></i></div>
            <div class="stat-info"><span class="stat-label">مشاركون جلبوا زواراً</span><span class="stat-value">${(stats.active_sharers || 0).toLocaleString('en')}</span></div>
          </div>
          <div class="stat-card">
            <div class="stat-icon" style="background:#fef3c7;color:#d97706;"><i data-lucide="award"></i></div>
            <div class="stat-info"><span class="stat-label">أكثر منصة مشاركة</span><span class="stat-value" style="font-size:16px;">${escapeHTML(stats.top_platform || '—')}</span></div>
          </div>
        </div>
        <div class="card">
          <div class="card-header">
            <h2>سجل روابط المشاركة (SI)</h2>
          </div>
          <div class="table-responsive">
            <table>
              <thead><tr><th>المقال</th><th>كود SI</th><th>المنصة</th><th>الزوار</th><th>الرابط</th><th>تاريخ المشاركة</th><th>آخر زيارة</th></tr></thead>
              <tbody>${rows || `<tr><td colspan="7"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد مشاركات مسجلة بعد</p></div></td></tr>`}</tbody>
            </table>
          </div>
          ${pagHtml}
        </div>`;
      refreshIcons();
    })
    .catch(() => { container.innerHTML = `<div class="error-msg">تعذّر الاتصال</div>`; });
}

// ---------- Overview ----------
function renderOverview(container) {
  fetch('api.php?action=get_stats', { cache: 'no-store' })
    .then(r => r.json())
    .then(data => {
      if (!data.success) { container.innerHTML = `<div class="error-msg">${escapeHTML(data.message)}</div>`; return; }
      var s = data.stats || {};
      var t = data.today || { visitors: 0, visits: 0, article_visits: 0, short_visits: 0, banner_clicks: 0, good_bots: 0, blocked_bots: 0 };

      var topPostsHtml = (data.top_posts || []).map(p => `
        <div class="overview-list-item">
          <div style="min-width:0; flex:1;">
            <a href="javascript:void(0)" onclick="urlEditPost(${p.id})" class="overview-list-title" style="display:block;">${escapeHTML(p.title)}</a>
            <div class="overview-list-meta">التراكمي: ${Number(p.views || 0).toLocaleString('en')} مشاهدة</div>
          </div>
          <span class="overview-metric-pill">${Number(p.visits_7d || 0).toLocaleString('en')} زيارة (7 أيام)</span>
        </div>`).join('') || '<div class="empty-state" style="padding:20px;"><p>لا توجد بيانات بعد</p></div>';

      var topShortsHtml = (data.top_shorts || []).map(p => `
        <div class="overview-list-item">
          <div style="min-width:0; flex:1;">
            <a href="javascript:void(0)" onclick="urlEditShortPost(${p.id})" class="overview-list-title" style="display:block;">${escapeHTML(p.title || p.slug)}</a>
            <div class="overview-list-meta"><code>/${escapeHTML(p.slug || '')}</code> • التراكمي: ${Number(p.views || 0).toLocaleString('en')}</div>
          </div>
          <span class="overview-metric-pill">${Number(p.visits_7d || 0).toLocaleString('en')} زيارة</span>
        </div>`).join('') || '<div class="empty-state" style="padding:20px;"><p>لا توجد منشورات قصيرة بعد</p></div>';

      var topBannersHtml = (data.top_banners || []).map(b => `
        <div class="overview-list-item">
          <div style="min-width:0; flex:1;">
            <div class="overview-list-title">${escapeHTML(b.name)}</div>
            <div class="overview-list-meta">المعرف: <code>${escapeHTML(b.id)}</code></div>
          </div>
          <span class="overview-metric-pill">${Number(b.clicks_7d || 0).toLocaleString('en')} نقرة</span>
        </div>`).join('') || '<div class="empty-state" style="padding:20px;"><p>لا توجد نقرات بنرات بعد</p></div>';

      var recentBotsHtml = (data.recent_bots || []).map(b => {
        var isBlocked = b.action_taken === 'blocked';
        var badgeCls = isBlocked ? 'badge-bot-malicious' : 'badge-bot-good';
        var statusTxt = isBlocked ? 'محظور 403' : 'مسموح';
        return `
          <div class="overview-list-item">
            <div style="min-width:0; flex:1;">
              <div class="overview-list-title">${escapeHTML(b.bot_name)} <span class="badge ${badgeCls}" style="margin-right:6px;">${statusTxt}</span></div>
              <div class="overview-list-meta" style="direction:ltr; text-align:right;">${escapeHTML(b.ip_address)} • ${escapeHTML((b.request_uri || '/').slice(0, 45))}</div>
            </div>
            <span style="font-size:11px; color:var(--text-muted); white-space:nowrap;">${escapeHTML((b.created_at || '').substring(11, 16))}</span>
          </div>`;
      }).join('') || '<div class="empty-state" style="padding:20px;"><p>لم يتم رصد بوتات بعد</p></div>';

      container.innerHTML = `
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
              <div class="bot-filter-banner">
                <i data-lucide="shield-check" style="width:15px;height:15px;"></i>
                نظام تصفية وحظر البوتات مفعّل — الإحصائيات أدناه للزوار الحقيقيين فقط
              </div>
              <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <button class="btn" onclick="loadSection('analytics')"><i data-lucide="line-chart"></i> التحليلات الكاملة</button>
                <button class="btn btn-secondary" onclick="loadSection('bots')"><i data-lucide="shield-alert"></i> حماية البوتات</button>
              </div>
            </div>

            <div class="stats-grid">
              <div class="stat-card">
                <div class="stat-icon" style="background:#dbeafe; color:#2563eb;"><i data-lucide="users"></i></div>
                <div class="stat-info">
                  <span class="stat-label">زوار اليوم (حقيقيون)</span>
                  <span class="stat-value">${Number(t.visitors || 0).toLocaleString('en')}</span>
                  <small style="color:var(--text-muted); font-size:11.5px;">${Number(t.visits || 0).toLocaleString('en')} مشاهدة صفحة اليوم</small>
                </div>
              </div>
              <div class="stat-card">
                <div class="stat-icon" style="background:#fffbeb; color:#d97706;"><i data-lucide="newspaper"></i></div>
                <div class="stat-info">
                  <span class="stat-label">المقالات (Posts)</span>
                  <span class="stat-value">${Number(t.article_visits || 0).toLocaleString('en')} <small style="font-size:12px;font-weight:600;color:var(--text-muted);">اليوم</small></span>
                  <small style="color:var(--text-muted); font-size:11.5px;">الإجمالي: ${Number(s.posts || 0).toLocaleString('en')} مقال (${Number(s.views || 0).toLocaleString('en')} مشاهدة)</small>
                </div>
              </div>
              <div class="stat-card">
                <div class="stat-icon" style="background:#ede9fe; color:#7c3aed;"><i data-lucide="zap"></i></div>
                <div class="stat-info">
                  <span class="stat-label">الشورتس والروابط (Shorts)</span>
                  <span class="stat-value">${Number(t.short_visits || 0).toLocaleString('en')} <small style="font-size:12px;font-weight:600;color:var(--text-muted);">اليوم</small></span>
                  <small style="color:var(--text-muted); font-size:11.5px;">${Number(s.shorts || 0)} منشور قصير | ${Number(s.short_links || 0)} رابط مختصر</small>
                </div>
              </div>
              <div class="stat-card">
                <div class="stat-icon" style="background:#ecfdf5; color:#059669;"><i data-lucide="mouse-pointer-click"></i></div>
                <div class="stat-info">
                  <span class="stat-label">نقرات البنرات اليوم</span>
                  <span class="stat-value">${Number(t.banner_clicks || 0).toLocaleString('en')}</span>
                  <small style="color:var(--text-muted); font-size:11.5px;">البنرات النشطة: ${Number(s.banners || 0)}</small>
                </div>
              </div>
              <div class="stat-card">
                <div class="stat-icon" style="background:#fee2e2; color:#dc2626;"><i data-lucide="shield-ban"></i></div>
                <div class="stat-info">
                  <span class="stat-label">بوتات خبيثة مُنعت اليوم</span>
                  <span class="stat-value" style="color:#dc2626;">${Number(t.blocked_bots || 0).toLocaleString('en')}</span>
                  <small style="color:var(--text-muted); font-size:11.5px;">بوتات موثوقة مسموحة اليوم: ${Number(t.good_bots || 0).toLocaleString('en')}</small>
                </div>
              </div>
              <div class="stat-card">
                <div class="stat-icon" style="background:#fff1f2; color:#e11d48;"><i data-lucide="message-circle"></i></div>
                <div class="stat-info">
                  <span class="stat-label">الأقسام والتعليقات</span>
                  <span class="stat-value">${Number(s.comments || 0).toLocaleString('en')} <small style="font-size:12px;font-weight:600;color:var(--text-muted);">تعليق</small></span>
                  <small style="color:var(--text-muted); font-size:11.5px;">الأقسام: ${Number(s.categories || 0)}</small>
                </div>
              </div>
            </div>

            <div class="overview-panels-grid">
              <div class="card">
                <div class="card-header">
                  <h2><i data-lucide="newspaper"></i> أكثر المقالات زيارة (7 أيام)</h2>
                  <button class="btn btn-secondary" style="padding:5px 12px;font-size:12px;" onclick="analyticsState.tableTab='posts'; loadSection('analytics');">التفاصيل</button>
                </div>
                <div class="overview-list">${topPostsHtml}</div>
              </div>

              <div class="card">
                <div class="card-header">
                  <h2><i data-lucide="zap"></i> أكثر الشورتس زيارة (7 أيام)</h2>
                  <button class="btn btn-secondary" style="padding:5px 12px;font-size:12px;" onclick="analyticsState.tableTab='shorts'; loadSection('analytics');">التفاصيل</button>
                </div>
                <div class="overview-list">${topShortsHtml}</div>
              </div>

              <div class="card">
                <div class="card-header">
                  <h2><i data-lucide="image"></i> أكثر البنرات نقراً (7 أيام)</h2>
                  <button class="btn btn-secondary" style="padding:5px 12px;font-size:12px;" onclick="analyticsState.tableTab='banners'; loadSection('analytics');">التفاصيل</button>
                </div>
                <div class="overview-list">${topBannersHtml}</div>
              </div>

              <div class="card">
                <div class="card-header">
                  <h2><i data-lucide="bot"></i> آخر البوتات المرصودة</h2>
                  <button class="btn btn-secondary" style="padding:5px 12px;font-size:12px;" onclick="loadSection('bots');">إدارة الحماية</button>
                </div>
                <div class="overview-list">${recentBotsHtml}</div>
              </div>
            </div>
          `;
      refreshIcons();
    })
    .catch(() => { container.innerHTML = `<div class="error-msg">تعذّر الاتصال بالخادم</div>`; });
}

// =========================================================
// ================= ANALYTICS DASHBOARD ===================
// =========================================================

var analyticsState = {
  range: 'last_7_days',
  customStart: '',
  customEnd: '',
  customOpen: false,
  tableTab: 'daily', // 'daily' | 'posts' | 'shorts' | 'banners' | 'bots' | 'visits' | 'categories'
  postsPage: 1,
  postsSearch: '',
  postsSort: 'period_visits',
  postsOrder: 'DESC',
  filterTableByRange: false,
  shortsSearch: '',
  bannersSubTab: 'summary', // 'summary' | 'clicks'
  adsPage: 1,
  adsSearch: '',
  adsSourceFilter: '',
  visitsPage: 1,
  visitsSearch: '',
  visitsTypeFilter: '',
  botsSubTab: 'summary', // 'summary' | 'logs' | 'rules'
  botsPage: 1,
  botsSearch: '',
  botsStatusFilter: '',
  rawTrends: null,
  rawDist: null,
  rawComp: null,
  loading: false,
  loadId: 0,
  loadController: null
};

var analyticsChartInstances = {};

function destroyAnalyticsCharts() {
  Object.keys(analyticsChartInstances).forEach(k => {
    if (analyticsChartInstances[k]) {
      try { analyticsChartInstances[k].destroy(); } catch (e) { }
      delete analyticsChartInstances[k];
    }
  });
}

function getChartThemeColors() {
  var isDark = document.documentElement.classList.contains('dark-mode');
  return {
    textColor: isDark ? '#94a3b8' : '#64748b',
    gridColor: isDark ? 'rgba(255, 255, 255, 0.07)' : 'rgba(15, 23, 42, 0.06)',
    surfaceColor: isDark ? '#1e293b' : '#ffffff',
    brand: '#f59e0b',
    indigo: '#6366f1',
    emerald: '#10b981',
    blue: '#3b82f6',
    rose: '#f43f5e',
    purple: '#8b5cf6',
    muted: isDark ? '#475569' : '#cbd5e1'
  };
}

function renderAnalytics(container) {
  installAnalyticsErrorDiagnostics();
  destroyAnalyticsCharts();
  container.innerHTML = `
        <div id="analytics-toolbar-root"></div>
        <div id="analytics-loading-banner" class="analytics-loading-banner" role="status" aria-live="polite" hidden>
          <span class="analytics-loading-spinner" aria-hidden="true"></span>
          <span>جاري تحميل التحليلات حسب الفترة المختارة…</span>
        </div>
        <div id="analytics-kpis-root">
          <div class="kpi-grid">
            <div class="card"><div class="loader-shimmer" style="height:80px;"></div></div>
            <div class="card"><div class="loader-shimmer" style="height:80px;"></div></div>
            <div class="card"><div class="loader-shimmer" style="height:80px;"></div></div>
            <div class="card"><div class="loader-shimmer" style="height:80px;"></div></div>
          </div>
        </div>
        <div id="analytics-charts-root"></div>
        <div id="analytics-tables-root"></div>
      `;
  loadAnalyticsData();
}

function renderBotsFirewallSection(container) {
  container.innerHTML = `
    <div id="bots-standalone-toolbar"></div>
    <div id="analytics-tab-content" class="analytics-table-card">
      <div class="loader-shimmer" style="height:160px;"></div>
    </div>
  `;
  renderBotsStandaloneToolbar();
  loadAnalyticsBotsTab(1);
}

function renderBotsStandaloneToolbar() {
  var tb = document.getElementById('bots-standalone-toolbar');
  if (!tb) return;
  var ranges = [
    { id: 'today', label: 'اليوم' },
    { id: 'yesterday', label: 'أمس' },
    { id: 'last_7_days', label: 'آخر 7 أيام' },
    { id: 'last_30_days', label: 'آخر 30 يوماً' }
  ];
  tb.innerHTML = `
    <div class="analytics-toolbar">
      <div class="analytics-toolbar-top">
        <div class="filter-pills">
          ${ranges.map(r => `<button class="filter-pill ${analyticsState.range === r.id ? 'active' : ''}" onclick="analyticsState.range='${r.id}'; renderBotsStandaloneToolbar(); loadAnalyticsBotsTab(1);">${r.label}</button>`).join('')}
        </div>
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
          <span class="bot-filter-banner"><i data-lucide="shield-check" style="width:14px;height:14px;"></i> الحظر التلقائي للبوتات الخبيثة (403)</span>
          <button class="btn btn-secondary" style="padding:6px 12px;font-size:12.5px;" onclick="loadAnalyticsBotsTab(analyticsState.botsPage)"><i data-lucide="refresh-cw"></i> تحديث</button>
        </div>
      </div>
    </div>`;
  refreshIcons();
}

function installAnalyticsErrorDiagnostics() {
  if (window.__9styAnalyticsDiagnosticsInstalled) return;
  window.__9styAnalyticsDiagnosticsInstalled = true;
  window.addEventListener('error', function (event) {
    if (document.getElementById('analytics-toolbar-root')) {
      console.error('[9sty Analytics] Uncaught browser error:', event.message, event.filename, event.lineno);
    }
  });
}

function buildAnalyticsQuery(action) {
  var q = `api.php?action=${action}&range=${encodeURIComponent(analyticsState.range)}`;
  if (analyticsState.range === 'custom') {
    if (analyticsState.customStart) q += `&start_date=${encodeURIComponent(analyticsState.customStart)}`;
    if (analyticsState.customEnd) q += `&end_date=${encodeURIComponent(analyticsState.customEnd)}`;
  }
  return q;
}

function setAnalyticsLoading(isLoading) {
  var banner = document.getElementById('analytics-loading-banner');
  if (banner) banner.hidden = !isLoading;
  var toolbar = document.getElementById('analytics-toolbar-root');
  if (toolbar) toolbar.setAttribute('aria-busy', isLoading ? 'true' : 'false');
}

function fetchAnalyticsJson(action, signal) {
  var url = buildAnalyticsQuery(action);
  return fetch(url, { cache: 'no-store', signal: signal }).then(function (response) {
    return response.text().then(function (body) {
      var data;
      try {
        data = JSON.parse(body);
      } catch (parseError) {
        throw new Error('Invalid JSON from ' + action + ' (HTTP ' + response.status + ')');
      }
      if (!response.ok) {
        throw new Error((data && data.message) || ('HTTP ' + response.status + ' from ' + action));
      }
      return data;
    });
  });
}

var analyticsDataCache = {};

function normalizeKpis(kpis) {
  kpis = kpis || {};
  var defaults = {
    visitors: { unique_visitors: 0, prev_unique_visitors: 0, total_visits: 0, prev_total_visits: 0, today_visitors: 0, today_visits: 0, home_visits: 0, category_visits: 0, all_time_visits: 0, change: { pct: 0, trend: 'neutral', label: '0%' }, visits_change: { pct: 0, trend: 'neutral', label: '0%' } },
    posts: { all_time: 0, published: 0, draft: 0, archived: 0, current: 0, previous: 0, period_visits: 0, all_time_views: 0, change: { pct: 0, trend: 'neutral', label: '0%' }, visits_change: { pct: 0, trend: 'neutral', label: '0%' } },
    shorts: { short_posts_total: 0, short_posts_published: 0, short_posts_views: 0, short_posts_period_visits: 0, short_links_total: 0, short_links_period_clicks: 0, short_links_total_clicks: 0, total_period_visits: 0, prev_period_visits: 0, change: { pct: 0, trend: 'neutral', label: '0%' } },
    views: { all_time: 0, avg: 0, max: 0, period_visits: 0, prev_visits: 0, change: { pct: 0, trend: 'neutral', label: '0%' }, has_tracking: false, total_visits: 0 },
    ads_clicks: { all_time: 0, current: 0, previous: 0, change: { pct: 0, trend: 'neutral', label: '0%' }, top_source: '—' },
    comments: { all_time: 0, current: 0, previous: 0, change: { pct: 0, trend: 'neutral', label: '0%' }, approved: 0, hidden: 0, replies: 0 },
    short_links: { all_time: 0, current: 0, previous: 0, change: { pct: 0, trend: 'neutral', label: '0%' }, total_clicks: 0 },
    bots: { total: 0, previous: 0, good: 0, blocked: 0, suspicious: 0, all_time_blocked: 0, active_rules: 0, change: { pct: 0, trend: 'neutral', label: '0%' } },
    geo: { top_country: 'المغرب', top_country_visits: 0, countries_cnt: 0, top_source: 'direct', top_source_visits: 0 },
    users: { all_time: 0, admins: 0, editors: 0, current: 0, previous: 0, change: { pct: 0, trend: 'neutral', label: '0%' } },
    categories: { total: 0, active: 0 },
    monetization: { banners: 0, banners_total: 0, adsense: 0 }
  };

  Object.keys(defaults).forEach(function (k) {
    if (!kpis[k] || typeof kpis[k] !== 'object') {
      kpis[k] = Object.assign({}, defaults[k]);
    } else {
      kpis[k] = Object.assign({}, defaults[k], kpis[k]);
    }
    if (!kpis[k].change || typeof kpis[k].change !== 'object') {
      kpis[k].change = { pct: 0, trend: 'neutral', label: '0%' };
    }
  });

  return kpis;
}

function loadAnalyticsData(forceRefresh) {
  if (analyticsState.loadController) analyticsState.loadController.abort();
  analyticsState.loadController = new AbortController();
  var requestId = ++analyticsState.loadId;
  var requestSignal = analyticsState.loadController.signal;

  var cacheKey = analyticsState.range + '_' + (analyticsState.customStart || '') + '_' + (analyticsState.customEnd || '');
  var cached = analyticsDataCache[cacheKey];

  if (cached && !forceRefresh) {
    renderAnalyticsToolbar(cached.overview.period);
    renderAnalyticsKPIs(cached.overview.kpis, cached.overview.sparklines, cached.overview.period);
    renderAnalyticsCharts(cached.trends, cached.dist, cached.comp);
    renderAnalyticsTables();
    loadActiveAnalyticsTab();
    return;
  }

  analyticsState.loading = true;
  setAnalyticsLoading(true);
  var tbRoot = document.getElementById('analytics-toolbar-root');

  Promise.all([
    fetchAnalyticsJson('analytics_overview', requestSignal),
    fetchAnalyticsJson('analytics_trends', requestSignal),
    fetchAnalyticsJson('analytics_distribution', requestSignal),
    fetchAnalyticsJson('analytics_comparison', requestSignal)
  ])
    .then(([overviewData, trendsData, distData, compData]) => {
      if (requestId !== analyticsState.loadId) return;
      analyticsState.loading = false;
      setAnalyticsLoading(false);

      if (!overviewData || !overviewData.success) {
        if (tbRoot) tbRoot.innerHTML = `<div class="error-msg">${escapeHTML((overviewData && overviewData.message) || 'حدث خطأ أثناء تحميل التحليلات')}</div>`;
        return;
      }

      overviewData.kpis = normalizeKpis(overviewData.kpis);
      analyticsState.rawTrends = (trendsData && trendsData.success) ? trendsData : null;
      analyticsState.rawDist = (distData && distData.success) ? distData : null;
      analyticsState.rawComp = (compData && compData.success) ? compData : null;

      analyticsDataCache[cacheKey] = {
        overview: overviewData,
        trends: analyticsState.rawTrends,
        dist: analyticsState.rawDist,
        comp: analyticsState.rawComp
      };

      renderAnalyticsToolbar(overviewData.period);
      renderAnalyticsKPIs(overviewData.kpis, overviewData.sparklines, overviewData.period);
      renderAnalyticsCharts(analyticsState.rawTrends, analyticsState.rawDist, analyticsState.rawComp);
      renderAnalyticsTables();
      loadActiveAnalyticsTab();
    })
    .catch(err => {
      if (requestId !== analyticsState.loadId || err.name === 'AbortError') return;
      analyticsState.loading = false;
      setAnalyticsLoading(false);
      if (tbRoot) tbRoot.innerHTML = `<div class="error-msg">تعذّر تحميل بيانات التحليلات: ${escapeHTML(err.message || '')}</div>`;
    });
}

function loadActiveAnalyticsTab() {
  switch (analyticsState.tableTab) {
    case 'daily': loadAnalyticsDailyTable(); break;
    case 'posts': loadAnalyticsTopPosts(analyticsState.postsPage); break;
    case 'shorts': loadAnalyticsShortsTab(); break;
    case 'banners': loadAnalyticsBannersTab(); break;
    case 'bots': loadAnalyticsBotsTab(analyticsState.botsPage); break;
    case 'visits': loadAnalyticsVisitsTable(analyticsState.visitsPage); break;
    case 'categories': loadAnalyticsCategoriesTable(); break;
    default: loadAnalyticsDailyTable(); break;
  }
}

// ---------- Toolbar & Date Filter ----------
function renderAnalyticsToolbar(period) {
  var root = document.getElementById('analytics-toolbar-root');
  if (!root) return;

  var ranges = [
    { id: 'today', label: 'اليوم' },
    { id: 'yesterday', label: 'أمس' },
    { id: 'this_week', label: 'هذا الأسبوع' },
    { id: 'last_week', label: 'الأسبوع الماضي' },
    { id: 'this_month', label: 'هذا الشهر' },
    { id: 'last_month', label: 'الشهر الماضي' },
    { id: 'last_7_days', label: 'آخر 7 أيام' },
    { id: 'last_30_days', label: 'آخر 30 يوماً' },
    { id: 'custom', label: 'نطاق مخصص', icon: 'calendar-range' }
  ];

  var pillsHtml = ranges.map(r => {
    var active = (analyticsState.range === r.id) ? 'active' : '';
    var iconHtml = r.icon ? `<i data-lucide="${r.icon}"></i>` : '';
    return `<button class="filter-pill ${active}" onclick="setAnalyticsFilter('${r.id}')">${iconHtml}${r.label}</button>`;
  }).join('');

  var customBoxStyle = analyticsState.customOpen ? 'display:flex;' : 'display:none;';
  var customStartVal = analyticsState.customStart || (period ? period.curr_start : '');
  var customEndVal = analyticsState.customEnd || (period ? period.curr_end : '');

  root.innerHTML = `
        <div class="analytics-toolbar">
          <div class="analytics-toolbar-top">
            <div class="filter-pills">${pillsHtml}</div>
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
              <span class="bot-filter-banner" title="كل الإحصائيات مفلترة من الزواحف والبوتات">
                <i data-lucide="shield-check" style="width:14px;height:14px;"></i>
                مفلتر من البوتات
              </span>
              <div class="analytics-period-badge" title="النطاق المعتمد">
                <i data-lucide="calendar"></i>
                <span>${escapeHTML(period ? period.label : '')} (${period ? period.curr_start : ''} إلى ${period ? period.curr_end : ''})</span>
              </div>
              <button class="btn btn-secondary" style="padding:6px 12px; font-size:12.5px;" onclick="loadAnalyticsData(true)" title="تحديث البيانات">
                <i data-lucide="refresh-cw"></i> تحديث
              </button>
            </div>
          </div>

          <div class="custom-range-card" id="custom-range-card" style="${customBoxStyle}">
            <div class="custom-range-inputs">
              <div class="form-group">
                <label for="ana-start-date">من تاريخ:</label>
                <input type="date" id="ana-start-date" value="${customStartVal}">
              </div>
              <div class="form-group">
                <label for="ana-end-date">إلى تاريخ:</label>
                <input type="date" id="ana-end-date" value="${customEndVal}">
              </div>
            </div>
            <div class="custom-range-actions">
              <button class="btn" onclick="applyCustomDateFilter()"><i data-lucide="check"></i> تطبيق النطاق</button>
              <button class="btn btn-secondary" onclick="resetCustomDateFilter()"><i data-lucide="rotate-ccw"></i> إلغاء</button>
            </div>
          </div>
        </div>
      `;
  refreshIcons();
}

function setAnalyticsFilter(range) {
  if (range === 'custom') {
    analyticsState.customOpen = !analyticsState.customOpen;
    var box = document.getElementById('custom-range-card');
    if (box) box.style.display = analyticsState.customOpen ? 'flex' : 'none';
    if (!analyticsState.customOpen && analyticsState.range === 'custom') {
      analyticsState.range = 'last_7_days';
      loadAnalyticsData();
    }
    return;
  }
  analyticsState.customOpen = false;
  analyticsState.range = range;
  loadAnalyticsData();
}

function applyCustomDateFilter() {
  var s = document.getElementById('ana-start-date').value;
  var e = document.getElementById('ana-end-date').value;
  if (!s || !e) { showToast('يرجى تحديد تاريخ البداية والنهاية معاً', 'error'); return; }
  if (s > e) { showToast('تاريخ البداية يجب أن يكون قبل أو يساوي تاريخ النهاية', 'error'); return; }
  analyticsState.customStart = s;
  analyticsState.customEnd = e;
  analyticsState.range = 'custom';
  analyticsState.customOpen = true;
  loadAnalyticsData();
}

function resetCustomDateFilter() {
  analyticsState.customOpen = false;
  analyticsState.customStart = '';
  analyticsState.customEnd = '';
  analyticsState.range = 'last_7_days';
  loadAnalyticsData();
}

// ---------- KPI Cards & Sparklines ----------
function renderAnalyticsKPIs(kpis, sparklines, period) {
  var root = document.getElementById('analytics-kpis-root');
  if (!root || !kpis) return;

  function renderBadge(changeObj) {
    if (!changeObj) return '';
    var trend = changeObj.trend;
    var icon = trend === 'up' ? 'trending-up' : trend === 'down' ? 'trending-down' : 'minus';
    return `<span class="kpi-badge ${trend}"><i data-lucide="${icon}"></i> ${escapeHTML(changeObj.label)}</span>`;
  }

  var vis = kpis.visitors || {};
  var pst = kpis.posts || {};
  var sht = kpis.shorts || {};
  var ads = kpis.ads_clicks || {};
  var cmt = kpis.comments || {};
  var bot = kpis.bots || {};
  var geo = kpis.geo || {};

  var sourceNamesMap = {
    direct: 'دخول مباشر (Direct)',
    google: 'بحث جوجل (Google)',
    facebook: 'فيسبوك (Facebook)',
    whatsapp: 'واتساب (WhatsApp)',
    telegram: 'تيليغرام (Telegram)',
    instagram: 'إنستغرام (Instagram)',
    twitter: 'إكس / تويتر',
    tiktok: 'تيك توك'
  };
  var topSrcLabel = sourceNamesMap[geo.top_source] || geo.top_source || 'مباشر';

  root.innerHTML = `
        <div class="kpi-grid">
          <!-- 1. Unique Human Visitors -->
          <div class="kpi-card">
            <div class="kpi-top">
              <div class="kpi-title-wrap">
                <div class="kpi-icon" style="background:#dbeafe; color:#2563eb;"><i data-lucide="users"></i></div>
                <span class="kpi-label">الزوار الحقيقيون (بشري)</span>
              </div>
              ${renderBadge(vis.change)}
            </div>
            <div class="kpi-body">
              <div>
                <div class="kpi-main-val">${Number(vis.unique_visitors || 0).toLocaleString('en')}</div>
                <small style="color:var(--text-muted); font-size:12px;">${Number(vis.total_visits || 0).toLocaleString('en')} زيارة صفحة</small>
              </div>
              <canvas class="kpi-sparkline" id="sparkline-visitors" width="80" height="32"></canvas>
            </div>
            <div class="kpi-footer">
              <span>اليوم: <strong>${Number(vis.today_visitors || 0).toLocaleString('en')}</strong> زائر</span>
              <span>الرئيسية: <strong>${Number(vis.home_visits || 0).toLocaleString('en')}</strong></span>
            </div>
          </div>

          <!-- 2. Articles / Posts Visits -->
          <div class="kpi-card">
            <div class="kpi-top">
              <div class="kpi-title-wrap">
                <div class="kpi-icon" style="background:#fef3c7; color:#d97706;"><i data-lucide="newspaper"></i></div>
                <span class="kpi-label">زيارات المقالات (Posts)</span>
              </div>
              ${renderBadge(pst.visits_change)}
            </div>
            <div class="kpi-body">
              <div>
                <div class="kpi-main-val">${Number(pst.period_visits || 0).toLocaleString('en')}</div>
                <small style="color:var(--text-muted); font-size:12px;">منشور: ${Number(pst.published || 0).toLocaleString('en')} مقال</small>
              </div>
              <canvas class="kpi-sparkline" id="sparkline-posts" width="80" height="32"></canvas>
            </div>
            <div class="kpi-footer">
              <span>مقالات جديدة: <strong>${Number(pst.current || 0).toLocaleString('en')}</strong></span>
              <span>التراكمي: <strong>${Number(pst.all_time_views || 0).toLocaleString('en')}</strong></span>
            </div>
          </div>

          <!-- 3. Shorts (Short Posts + Short Links) -->
          <div class="kpi-card">
            <div class="kpi-top">
              <div class="kpi-title-wrap">
                <div class="kpi-icon" style="background:#ede9fe; color:#7c3aed;"><i data-lucide="zap"></i></div>
                <span class="kpi-label">زيارات الشورتس والروابط</span>
              </div>
              ${renderBadge(sht.change)}
            </div>
            <div class="kpi-body">
              <div>
                <div class="kpi-main-val">${Number(sht.total_period_visits || 0).toLocaleString('en')}</div>
                <small style="color:var(--text-muted); font-size:12px;">منشورات قصيرة: ${Number(sht.short_posts_period_visits || 0)} | روابط: ${Number(sht.short_links_period_clicks || 0)}</small>
              </div>
            </div>
            <div class="kpi-footer">
              <span>عدد الشورتس: <strong>${Number(sht.short_posts_total || 0)}</strong></span>
              <span>الروابط المختصرة: <strong>${Number(sht.short_links_total || 0)}</strong></span>
            </div>
          </div>

          <!-- 4. Banners Clicks -->
          <div class="kpi-card">
            <div class="kpi-top">
              <div class="kpi-title-wrap">
                <div class="kpi-icon" style="background:#ecfdf5; color:#059669;"><i data-lucide="mouse-pointer-click"></i></div>
                <span class="kpi-label">نقرات البنرات (Banners)</span>
              </div>
              ${renderBadge(ads.change)}
            </div>
            <div class="kpi-body">
              <div>
                <div class="kpi-main-val">${Number(ads.current || 0).toLocaleString('en')}</div>
                <small style="color:var(--text-muted); font-size:12px; display:block; max-width:170px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">الأكثر: ${escapeHTML(ads.top_source || '—')}</small>
              </div>
              <canvas class="kpi-sparkline" id="sparkline-ads" width="80" height="32"></canvas>
            </div>
            <div class="kpi-footer">
              <span>إجمالي النقرات: <strong>${Number(ads.all_time || 0).toLocaleString('en')}</strong></span>
              <span>البنرات النشطة: <strong>${kpis.monetization.banners || 0}</strong></span>
            </div>
          </div>

          <!-- 5. Bots Detected & Blocked -->
          <div class="kpi-card" style="cursor:pointer;" onclick="switchAnalyticsTableTab('bots')">
            <div class="kpi-top">
              <div class="kpi-title-wrap">
                <div class="kpi-icon" style="background:#fee2e2; color:#dc2626;"><i data-lucide="shield-alert"></i></div>
                <span class="kpi-label">البوتات والحماية (Firewall)</span>
              </div>
              <span class="kpi-badge ${bot.blocked > 0 ? 'down' : 'neutral'}">${Number(bot.blocked || 0).toLocaleString('en')} محظور</span>
            </div>
            <div class="kpi-body">
              <div>
                <div class="kpi-main-val">${Number(bot.total || 0).toLocaleString('en')}</div>
                <small style="color:var(--text-muted); font-size:12px;">موثوقة: <strong style="color:#2563eb;">${Number(bot.good || 0)}</strong> | خبيثة مُنعت: <strong style="color:#dc2626;">${Number(bot.blocked || 0)}</strong></small>
              </div>
              <canvas class="kpi-sparkline" id="sparkline-bots" width="80" height="32"></canvas>
            </div>
            <div class="kpi-footer">
              <span>قواعد الحظر: <strong>${Number(bot.active_rules || 0)}</strong></span>
              <span>كل المحظور: <strong>${Number(bot.all_time_blocked || 0).toLocaleString('en')}</strong></span>
            </div>
          </div>

          <!-- 6. Comments -->
          <div class="kpi-card">
            <div class="kpi-top">
              <div class="kpi-title-wrap">
                <div class="kpi-icon" style="background:#fff1f2; color:#e11d48;"><i data-lucide="messages-square"></i></div>
                <span class="kpi-label">التعليقات والتفاعل</span>
              </div>
              ${renderBadge(cmt.change)}
            </div>
            <div class="kpi-body">
              <div class="kpi-main-val">${Number(cmt.current || 0).toLocaleString('en')}</div>
              <canvas class="kpi-sparkline" id="sparkline-comments" width="80" height="32"></canvas>
            </div>
            <div class="kpi-footer">
              <span>معتمد: <strong>${cmt.approved || 0}</strong> | ردود: <strong>${cmt.replies || 0}</strong></span>
              <span>التراكمي: <strong>${Number(cmt.all_time || 0).toLocaleString('en')}</strong></span>
            </div>
          </div>

          <!-- 7. Traffic Sources & Geo -->
          <div class="kpi-card">
            <div class="kpi-top">
              <div class="kpi-title-wrap">
                <div class="kpi-icon" style="background:#e0f2fe; color:#0284c7;"><i data-lucide="globe"></i></div>
                <span class="kpi-label">المصدر والدولة الأبرز</span>
              </div>
              <span class="badge" style="background:var(--brand-50); color:var(--brand-600); border:1px solid var(--brand-100);">${Number(geo.countries_cnt || 0)} دولة</span>
            </div>
            <div class="kpi-body">
              <div>
                <div style="font-size:18px; font-weight:800; color:var(--text);">${escapeHTML(topSrcLabel)}</div>
                <small style="color:var(--text-muted); font-size:12px;">${Number(geo.top_source_visits || 0).toLocaleString('en')} زيارة من المصدر</small>
              </div>
            </div>
            <div class="kpi-footer">
              <span>أكثر دولة: <strong>${escapeHTML(geo.top_country || '—')}</strong></span>
              <span>زياراتها: <strong>${Number(geo.top_country_visits || 0).toLocaleString('en')}</strong></span>
            </div>
          </div>
        </div>
      `;
  refreshIcons();

  setTimeout(() => {
    if (sparklines) {
      if (sparklines.visitors && sparklines.visitors.length > 1) {
        drawSparkline(document.getElementById('sparkline-visitors'), sparklines.visitors, '#2563eb', 'rgba(37, 99, 235, 0.25)');
      }
      if (sparklines.posts && sparklines.posts.length > 1) {
        drawSparkline(document.getElementById('sparkline-posts'), sparklines.posts, '#d97706', 'rgba(217, 119, 6, 0.25)');
      }
      var promoClickSparkline = analyticsState.rawTrends && analyticsState.rawTrends.ad_clicks;
      if (promoClickSparkline && promoClickSparkline.length > 1) {
        drawSparkline(document.getElementById('sparkline-ads'), promoClickSparkline, '#059669', 'rgba(5, 150, 105, 0.25)');
      }
      if (sparklines.comments && sparklines.comments.length > 1) {
        drawSparkline(document.getElementById('sparkline-comments'), sparklines.comments, '#e11d48', 'rgba(225, 29, 72, 0.25)');
      }
      if (sparklines.bots_blocked && sparklines.bots_blocked.length > 1) {
        drawSparkline(document.getElementById('sparkline-bots'), sparklines.bots_blocked, '#dc2626', 'rgba(220, 38, 38, 0.25)');
      }
    }
  }, 50);
}

function drawSparkline(canvas, data, strokeColor, fillColor) {
  if (!canvas || !data || data.length < 2) return;
  var ctx = canvas.getContext('2d');
  var w = canvas.width;
  var h = canvas.height;
  ctx.clearRect(0, 0, w, h);

  var min = Math.min(...data);
  var max = Math.max(...data);
  if (min === max) { max = min + 1; }

  var pad = 3;
  var step = (w - pad * 2) / (data.length - 1);

  ctx.beginPath();
  data.forEach((val, i) => {
    var x = pad + i * step;
    var y = h - pad - ((val - min) / (max - min)) * (h - pad * 2);
    if (i === 0) ctx.moveTo(x, y);
    else ctx.lineTo(x, y);
  });

  ctx.strokeStyle = strokeColor;
  ctx.lineWidth = 2;
  ctx.stroke();

  if (fillColor) {
    var grad = ctx.createLinearGradient(0, 0, 0, h);
    grad.addColorStop(0, fillColor);
    grad.addColorStop(1, 'rgba(255,255,255,0)');
    ctx.lineTo(w - pad, h);
    ctx.lineTo(pad, h);
    ctx.closePath();
    ctx.fillStyle = grad;
    ctx.fill();
  }
}

// ---------- Interactive Charts ----------
function renderAnalyticsCharts(trends, dist, comp) {
  var root = document.getElementById('analytics-charts-root');
  if (!root) return;

  root.innerHTML = `
        <div class="charts-grid">
          <!-- Chart 1: Daily Visitors & Content Visits -->
          <div class="chart-card full-width">
            <div class="chart-card-header">
              <div class="chart-title-wrap">
                <h3><i data-lucide="trending-up"></i> الزوار اليوميون وزيارات المقالات والشورتس والبنرات (يوم بيوم)</h3>
                <div class="chart-subtitle">يظهر عدد الزوار الحقيقيين يومياً مقارنة بالمقالات والشورتس ونقرات البنرات والبوتات المحظورة</div>
              </div>
            </div>
            <div class="chart-canvas-container tall">
              <canvas id="chart-activity-trends"></canvas>
            </div>
          </div>

          <!-- Chart 2: Top Banners (Resolved Names) -->
          <div class="chart-card">
            <div class="chart-card-header">
              <div class="chart-title-wrap">
                <h3><i data-lucide="mouse-pointer-click"></i> أداء البنرات في هذه الفترة</h3>
                <div class="chart-subtitle">أكثر البنرات والعروض حصداً للنقرات البشرية</div>
              </div>
            </div>
            <div class="chart-canvas-container">
              <canvas id="chart-ads-sources"></canvas>
            </div>
          </div>

          <!-- Chart 3: Content Type & Traffic Sources -->
          <div class="chart-card">
            <div class="chart-card-header">
              <div class="chart-title-wrap">
                <h3><i data-lucide="pie-chart"></i> توزيع الزيارات حسب نوع الصفحات</h3>
                <div class="chart-subtitle">الرئيسية vs المقالات vs الشورتس vs الأقسام vs الروابط</div>
              </div>
            </div>
            <div class="chart-canvas-container">
              <canvas id="chart-category-dist"></canvas>
            </div>
          </div>

          <!-- Chart 4: Comparison Chart -->
          <div class="chart-card full-width">
            <div class="chart-card-header">
              <div class="chart-title-wrap">
                <h3><i data-lucide="bar-chart-2"></i> مقارنة الأداء الشامل (الفترة الحالية مقابل السابقة)</h3>
                <div class="chart-subtitle">مقارنة الزوار الحقيقيين، الشورتس، البنرات، المقالات، والبوتات المحظورة</div>
              </div>
            </div>
            <div class="chart-canvas-container">
              <canvas id="chart-comparison"></canvas>
            </div>
          </div>
        </div>
      `;
  refreshIcons();

  if (typeof Chart === 'undefined') return;

  initChartActivityTrends(trends);
  initChartAdsSources(dist);
  initChartCategoryDist(dist);
  initChartComparison(comp);
}

function initChartActivityTrends(trends) {
  var canvas = document.getElementById('chart-activity-trends');
  if (!canvas) return;

  var colors = getChartThemeColors();
  var labels = (trends && trends.labels) ? trends.labels : [];
  var uniqueVisitors = (trends && trends.unique_visitors) ? trends.unique_visitors : [];
  var visitsData = (trends && trends.visits) ? trends.visits : [];
  var shortsData = (trends && trends.short_visits) ? trends.short_visits : [];
  var adsData = (trends && trends.ad_clicks) ? trends.ad_clicks : [];
  var blockedBots = (trends && trends.blocked_bots) ? trends.blocked_bots : [];

  var ctx = canvas.getContext('2d');
  var gradVisitors = ctx.createLinearGradient(0, 0, 0, 300);
  gradVisitors.addColorStop(0, 'rgba(37, 99, 235, 0.30)');
  gradVisitors.addColorStop(1, 'rgba(37, 99, 235, 0.0)');

  if (analyticsChartInstances.activity) {
    analyticsChartInstances.activity.destroy();
  }

  analyticsChartInstances.activity = new Chart(ctx, {
    type: 'line',
    data: {
      labels: labels,
      datasets: [
        {
          label: 'الزوار الفريدون (حقيقيون)',
          data: uniqueVisitors,
          borderColor: '#2563eb',
          backgroundColor: gradVisitors,
          borderWidth: 2.8,
          fill: true,
          tension: 0.3,
          pointRadius: 3.5,
          pointBackgroundColor: '#2563eb',
        },
        {
          label: 'إجمالي الزيارات البشرية',
          data: visitsData,
          borderColor: '#f59e0b',
          backgroundColor: 'transparent',
          borderWidth: 2.2,
          fill: false,
          tension: 0.3,
          pointRadius: 2.5,
          pointBackgroundColor: '#f59e0b',
        },
        {
          label: 'زيارات الشورتس',
          data: shortsData,
          borderColor: '#8b5cf6',
          backgroundColor: 'transparent',
          borderWidth: 2,
          fill: false,
          tension: 0.3,
          pointRadius: 2.5,
          pointBackgroundColor: '#8b5cf6',
        },
        {
          label: 'نقرات البنرات',
          data: adsData,
          borderColor: '#10b981',
          backgroundColor: 'transparent',
          borderWidth: 2,
          fill: false,
          tension: 0.3,
          pointRadius: 2.5,
          pointBackgroundColor: '#10b981',
        },
        {
          label: 'بوتات خبيثة محظورة',
          data: blockedBots,
          borderColor: '#ef4444',
          backgroundColor: 'transparent',
          borderWidth: 2,
          borderDash: [5, 4],
          fill: false,
          tension: 0.3,
          pointRadius: 2.5,
          pointBackgroundColor: '#ef4444',
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: {
          position: 'top',
          align: 'end',
          rtl: true,
          labels: { color: colors.textColor, font: { family: 'Cairo', size: 12, weight: 600 }, boxWidth: 12, boxHeight: 12, usePointStyle: true }
        },
        tooltip: { rtl: true, titleFont: { family: 'Cairo', weight: 700 }, bodyFont: { family: 'Cairo' }, padding: 10, cornerRadius: 8 }
      },
      scales: {
        x: { grid: { color: colors.gridColor, drawBorder: false }, ticks: { color: colors.textColor, font: { family: 'Outfit, Cairo', size: 11 } } },
        y: { beginAtZero: true, grid: { color: colors.gridColor, drawBorder: false }, ticks: { color: colors.textColor, font: { family: 'Outfit, Cairo', size: 11 }, precision: 0 } }
      }
    }
  });
}

function initChartAdsSources(dist) {
  var canvas = document.getElementById('chart-ads-sources');
  if (!canvas) return;

  var colors = getChartThemeColors();
  var sources = (dist && dist.ad_sources) ? dist.ad_sources : [];

  if (!sources || sources.length === 0) {
    canvas.parentElement.innerHTML = '<div class="empty-state" style="padding:40px;"><i data-lucide="inbox"></i><p>لا توجد نقرات بنرات في هذه الفترة</p></div>';
    refreshIcons();
    return;
  }

  var labels = sources.map(s => s.source || 'بدون منتج');
  var dataVals = sources.map(s => parseInt(s.clicks, 10));
  var palette = ['#10b981', '#3b82f6', '#f59e0b', '#8b5cf6', '#ec4899', '#06b6d4', '#64748b'];

  var ctx = canvas.getContext('2d');
  if (analyticsChartInstances.adsSources) analyticsChartInstances.adsSources.destroy();

  analyticsChartInstances.adsSources = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: labels,
      datasets: [{ data: dataVals, backgroundColor: palette.slice(0, labels.length), borderWidth: 2, borderColor: colors.surfaceColor, hoverOffset: 6 }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { position: 'right', rtl: true, labels: { color: colors.textColor, font: { family: 'Cairo', size: 12 }, boxWidth: 12, boxHeight: 12, usePointStyle: true } },
        tooltip: { rtl: true, callbacks: { label: item => ` ${(item.raw || 0).toLocaleString('en')} نقرة` } }
      },
      cutout: '62%'
    }
  });
}

function initChartCategoryDist(dist) {
  var canvas = document.getElementById('chart-category-dist');
  if (!canvas) return;

  var colors = getChartThemeColors();
  var pageTypes = (dist && dist.page_types) ? dist.page_types : [];
  var labelMap = {
    home: 'الصفحة الرئيسية',
    article: 'المقالات (Posts)',
    short_post: 'المنشورات القصيرة (Shorts)',
    short_link: 'الروابط المختصرة',
    category: 'صفحات الأقسام',
    other: 'أخرى'
  };

  if (!pageTypes || pageTypes.length === 0) {
    // Fallback to category distribution if site_visits has no rows yet
    var cats = (dist && dist.categories) ? dist.categories : [];
    if (!cats.length) {
      canvas.parentElement.innerHTML = '<div class="empty-state" style="padding:40px;"><i data-lucide="inbox"></i><p>لا توجد زيارات مسجلة في هذه الفترة بعد</p></div>';
      refreshIcons();
      return;
    }
    pageTypes = cats.map(c => ({ page_type: c.name, visits: c.total_views || c.post_count }));
  }

  var labels = pageTypes.map(p => labelMap[p.page_type] || p.page_type);
  var dataVals = pageTypes.map(p => parseInt(p.visits, 10) || 0);
  var palette = ['#2563eb', '#f59e0b', '#8b5cf6', '#10b981', '#06b6d4', '#64748b'];

  var ctx = canvas.getContext('2d');
  if (analyticsChartInstances.categories) analyticsChartInstances.categories.destroy();

  analyticsChartInstances.categories = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: labels,
      datasets: [{ data: dataVals, backgroundColor: palette.slice(0, labels.length), borderWidth: 2, borderColor: colors.surfaceColor, hoverOffset: 6 }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { position: 'right', rtl: true, labels: { color: colors.textColor, font: { family: 'Cairo', size: 12 }, boxWidth: 12, boxHeight: 12, usePointStyle: true } },
        tooltip: { rtl: true, callbacks: { label: item => ` ${(item.raw || 0).toLocaleString('en')} زيارة` } }
      },
      cutout: '62%'
    }
  });
}

function initChartComparison(comp) {
  var canvas = document.getElementById('chart-comparison');
  if (!canvas) return;

  var colors = getChartThemeColors();
  var cData = (comp && comp.comparison) ? comp.comparison : {};
  var periodLabels = (comp && comp.period) ? comp.period : { current: 'الحالية', previous: 'السابقة' };

  var metrics = [
    { label: 'الزوار الفريدون', key: 'visitors' },
    { label: 'إجمالي الزيارات', key: 'visits' },
    { label: 'الشورتس والروابط', key: 'shorts' },
    { label: 'نقرات البنرات', key: 'ad_clicks' },
    { label: 'المقالات الجديدة', key: 'posts' },
    { label: 'التعليقات', key: 'comments' },
    { label: 'بوتات محظورة', key: 'blocked_bots' },
  ];

  var labels = metrics.map(m => m.label);
  var currentVals = metrics.map(m => cData[m.key] ? cData[m.key].current : 0);
  var prevVals = metrics.map(m => cData[m.key] ? cData[m.key].previous : 0);

  var ctx = canvas.getContext('2d');
  if (analyticsChartInstances.comparison) analyticsChartInstances.comparison.destroy();

  analyticsChartInstances.comparison = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: labels,
      datasets: [
        { label: periodLabels.current || 'الفترة الحالية', data: currentVals, backgroundColor: '#f59e0b', borderRadius: 6, barPercentage: 0.6, categoryPercentage: 0.7 },
        { label: periodLabels.previous || 'الفترة السابقة', data: prevVals, backgroundColor: colors.muted, borderRadius: 6, barPercentage: 0.6, categoryPercentage: 0.7 }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { position: 'top', align: 'end', rtl: true, labels: { color: colors.textColor, font: { family: 'Cairo', size: 12 }, boxWidth: 12, boxHeight: 12, usePointStyle: true } },
        tooltip: {
          rtl: true,
          callbacks: {
            afterBody: items => {
              if (items.length > 0) {
                var item = cData[metrics[items[0].dataIndex].key];
                if (item && item.change) return `التغير: ${item.change.label}`;
              }
              return '';
            }
          }
        }
      },
      scales: {
        x: { grid: { display: false }, ticks: { color: colors.textColor, font: { family: 'Cairo', size: 12 } } },
        y: { beginAtZero: true, grid: { color: colors.gridColor, drawBorder: false }, ticks: { color: colors.textColor, precision: 0 } }
      }
    }
  });
}

function refreshAnalyticsChartsTheme() {
  if (analyticsState.rawTrends || analyticsState.rawDist || analyticsState.rawComp) {
    initChartActivityTrends(analyticsState.rawTrends);
    initChartAdsSources(analyticsState.rawDist);
    initChartCategoryDist(analyticsState.rawDist);
    initChartComparison(analyticsState.rawComp);
  }
}

// ---------- Detailed Tables Section ----------
function renderAnalyticsTables() {
  var root = document.getElementById('analytics-tables-root');
  if (!root) return;

  var tabs = [
    { id: 'daily', icon: 'calendar-days', label: 'الزوار يوم بيوم' },
    { id: 'posts', icon: 'newspaper', label: 'المقالات (Posts)' },
    { id: 'shorts', icon: 'zap', label: 'الشورتس والروابط (Shorts)' },
    { id: 'banners', icon: 'image', label: 'البنرات (Banners)' },
    { id: 'bots', icon: 'shield-alert', label: 'البوتات والحماية' },
    { id: 'visits', icon: 'footprints', label: 'سجل الزوار والمصادر' },
    { id: 'categories', icon: 'folder-tree', label: 'الأقسام' }
  ];

  root.innerHTML = `
        <div class="analytics-table-card">
          <div class="analytics-tabs">
            ${tabs.map(t => `
              <button class="analytics-tab-btn ${analyticsState.tableTab === t.id ? 'active' : ''}" onclick="switchAnalyticsTableTab('${t.id}')">
                <i data-lucide="${t.icon}"></i> ${t.label}
              </button>`).join('')}
          </div>
          <div id="analytics-tab-content">
            <div class="loader-shimmer" style="height:140px;"></div>
          </div>
        </div>
      `;
  refreshIcons();
}

function switchAnalyticsTableTab(tab) {
  analyticsState.tableTab = tab;
  renderAnalyticsTables();
  loadActiveAnalyticsTab();
}

// ===== Tab 1: Daily Breakdown (Day by Day) =====
function loadAnalyticsDailyTable() {
  var content = document.getElementById('analytics-tab-content');
  if (!content) return;
  content.innerHTML = '<div class="loader-shimmer" style="height:140px;"></div>';

  fetch(buildAnalyticsQuery('analytics_daily_breakdown'), { cache: 'no-store' })
    .then(r => r.json())
    .then(data => {
      if (!data.success) { content.innerHTML = `<div class="error-msg">${escapeHTML(data.message || 'خطأ')}</div>`; return; }
      var days = data.days || [];
      var tot = data.totals || {};

      var rows = days.map(d => `
        <tr>
          <td style="font-weight:700; direction:ltr; text-align:right;">${escapeHTML(d.date)}</td>
          <td style="font-weight:800; color:#2563eb;">${Number(d.unique_visitors).toLocaleString('en')}</td>
          <td style="font-weight:700;">${Number(d.total_visits).toLocaleString('en')}</td>
          <td>${Number(d.home_visits).toLocaleString('en')}</td>
          <td style="font-weight:700; color:#d97706;">${Number(d.article_visits).toLocaleString('en')}</td>
          <td style="font-weight:700; color:#7c3aed;">${Number(d.short_post_visits).toLocaleString('en')}</td>
          <td style="font-weight:700; color:#0284c7;">${Number(d.short_link_clicks).toLocaleString('en')}</td>
          <td style="font-weight:700; color:#059669;">${Number(d.banner_clicks).toLocaleString('en')}</td>
          <td><span class="badge badge-bot-good">${Number(d.good_bots).toLocaleString('en')}</span></td>
          <td><span class="badge badge-bot-malicious">${Number(d.blocked_bots).toLocaleString('en')}</span></td>
        </tr>`).join('');

      var totalsRow = `
        <tr class="daily-totals-row">
          <td>المجموع في الفترة</td>
          <td style="color:#2563eb;">${Number(tot.unique_visitors || 0).toLocaleString('en')}</td>
          <td>${Number(tot.total_visits || 0).toLocaleString('en')}</td>
          <td>—</td>
          <td style="color:#d97706;">${Number(tot.article_visits || 0).toLocaleString('en')}</td>
          <td style="color:#7c3aed;">${Number(tot.short_post_visits || 0).toLocaleString('en')}</td>
          <td style="color:#0284c7;">${Number(tot.short_link_clicks || 0).toLocaleString('en')}</td>
          <td style="color:#059669;">${Number(tot.banner_clicks || 0).toLocaleString('en')}</td>
          <td>${Number(tot.good_bots || 0).toLocaleString('en')}</td>
          <td style="color:#dc2626;">${Number(tot.blocked_bots || 0).toLocaleString('en')}</td>
        </tr>`;

      content.innerHTML = `
        <div class="analytics-summary-bar">
          <div class="analytics-stat-chip"><i data-lucide="users" style="color:#2563eb;"></i> مجموع الزوار الفريدين (يومياً): <strong>${Number(tot.unique_visitors || 0).toLocaleString('en')}</strong></div>
          <div class="analytics-stat-chip"><i data-lucide="eye" style="color:#d97706;"></i> زيارات المقالات: <strong>${Number(tot.article_visits || 0).toLocaleString('en')}</strong></div>
          <div class="analytics-stat-chip"><i data-lucide="zap" style="color:#7c3aed;"></i> الشورتس والروابط: <strong>${Number((tot.short_post_visits || 0) + (tot.short_link_clicks || 0)).toLocaleString('en')}</strong></div>
          <div class="analytics-stat-chip"><i data-lucide="mouse-pointer-click" style="color:#059669;"></i> نقرات البنرات: <strong>${Number(tot.banner_clicks || 0).toLocaleString('en')}</strong></div>
          <div class="analytics-stat-chip"><i data-lucide="shield-ban" style="color:#dc2626;"></i> بوتات محظورة: <strong>${Number(tot.blocked_bots || 0).toLocaleString('en')}</strong></div>
        </div>
        <div class="analytics-filter-controls">
          <div style="font-size:13px; color:var(--text-muted); font-weight:600;">تفاصيل الزوار والنشاط لكل يوم على حدة (${escapeHTML(data.period || '')})</div>
          <button class="btn btn-secondary" onclick="exportDailyCSV()" style="padding:6px 12px; font-size:12.5px;">
            <i data-lucide="download"></i> تصدير الجدول اليومي CSV
          </button>
        </div>
        <div class="table-responsive">
          <table>
            <thead>
              <tr>
                <th>التاريخ</th>
                <th>الزوار الفريدون</th>
                <th>إجمالي الزيارات</th>
                <th>الرئيسية</th>
                <th>المقالات</th>
                <th>الشورتس</th>
                <th>الروابط المختصرة</th>
                <th>نقرات البنرات</th>
                <th>بوتات مسموحة</th>
                <th>بوتات ممنوعة</th>
              </tr>
            </thead>
            <tbody>${rows}${totalsRow}</tbody>
          </table>
        </div>`;
      window.__lastDailyBreakdown = days;
      refreshIcons();
    })
    .catch(() => { content.innerHTML = `<div class="error-msg">تعذّر تحميل الجدول اليومي</div>`; });
}

function exportDailyCSV() {
  var days = window.__lastDailyBreakdown || [];
  if (!days.length) { showToast('لا توجد بيانات للتصدير', 'error'); return; }
  var csv = '\uFEFFالتاريخ,الزوار_الفريدون,إجمالي_الزيارات,الرئيسية,المقالات,الشورتس,الروابط_المختصرة,نقرات_البنرات,بوتات_مسموحة,بوتات_ممنوعة\n';
  days.forEach(d => {
    csv += `${d.date},${d.unique_visitors},${d.total_visits},${d.home_visits},${d.article_visits},${d.short_post_visits},${d.short_link_clicks},${d.banner_clicks},${d.good_bots},${d.blocked_bots}\n`;
  });
  var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
  var link = document.createElement('a');
  link.href = URL.createObjectURL(blob);
  link.setAttribute('download', `daily_analytics_${analyticsState.range}.csv`);
  document.body.appendChild(link); link.click(); document.body.removeChild(link);
  showToast('تم تصدير الجدول اليومي بنجاح');
}

// ===== Tab 2: Posts (Regular Articles) =====
function loadAnalyticsTopPosts(page = 1) {
  analyticsState.postsPage = page;
  var content = document.getElementById('analytics-tab-content');
  if (!content) return;

  var url = buildAnalyticsQuery('analytics_top_posts') + `&content_type=article&page=${page}&per_page=12&sort_by=${encodeURIComponent(analyticsState.postsSort)}&order=${encodeURIComponent(analyticsState.postsOrder)}`;
  if (analyticsState.postsSearch) url += `&search=${encodeURIComponent(analyticsState.postsSearch)}`;
  if (analyticsState.filterTableByRange) url += `&filter_date_range=1`;

  fetch(url, { cache: 'no-store' })
    .then(r => r.json())
    .then(data => {
      if (!data.success) { content.innerHTML = `<div class="error-msg">${escapeHTML(data.message || 'خطأ')}</div>`; return; }
      var rows = '';
      var statusMap = { published: 'منشور', draft: 'مسودة', archived: 'مؤرشف' };

      (data.posts || []).forEach((p, idx) => {
        var rank = (page - 1) * 12 + idx + 1;
        var rankBadge = rank <= 3
          ? `<span style="background:var(--brand-50); color:var(--brand-600); border:1px solid var(--brand-100); width:24px; height:24px; border-radius:50%; display:inline-grid; place-items:center; font-weight:800; font-size:12px;">${rank}</span>`
          : `<span style="color:var(--text-muted); font-weight:600; font-size:12px;">#${rank}</span>`;
        var img = p.image
          ? `<img class="thumb-preview" src="https://cdn.9sty.com/uploads/${p.image}" loading="lazy" width="46" height="32" style="border-radius:6px; object-fit:cover;">`
          : `<span style="color:var(--text-faint); font-size:11px;">—</span>`;
        var scBadge = p.short_code
          ? `<code style="background:var(--surface-2); padding:2px 6px; border-radius:4px; font-size:11px; color:var(--text-muted);">${escapeHTML(p.short_code)}</code>`
          : '';

        rows += `
              <tr>
                <td style="text-align:center; width:45px;">${rankBadge}</td>
                <td style="width:55px;">${img}</td>
                <td style="font-weight:600; max-width:280px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                  <a href="javascript:void(0)" onclick="urlEditPost(${p.id})" style="color:var(--text);">${escapeHTML(p.title)}</a>
                  ${scBadge ? '<div style="margin-top:2px;">' + scBadge + '</div>' : ''}
                </td>
                <td><span class="badge" style="background:var(--surface-2); border:1px solid var(--border); font-size:11.5px;">${escapeHTML(p.category_name || 'عام')}</span></td>
                <td style="font-weight:800; color:#2563eb;">${Number(p.period_visits || 0).toLocaleString('en')} <small style="color:var(--text-muted);font-weight:500;">(${Number(p.period_unique_visitors || 0)} زائر)</small></td>
                <td style="font-weight:700; color:var(--brand-600);">${Number(p.views || 0).toLocaleString('en')}</td>
                <td style="font-weight:700; color:#f43f5e;">${p.comments_count || 0}</td>
                <td><span class="badge ${p.status}">${statusMap[p.status] || p.status}</span></td>
                <td style="color:var(--text-muted); font-size:12px;">${escapeHTML(p.created_at ? p.created_at.substring(0, 10) : '')}</td>
                <td>
                  <div class="table-actions">
                    ${p.slug ? `<a class="act-btn" href="https://9sty.com/${encodeURIComponent(p.slug)}" target="_blank" title="معاينة"><i data-lucide="external-link"></i></a>` : ''}
                    <button class="act-btn" onclick="urlEditPost(${p.id})" title="تعديل"><i data-lucide="pencil"></i></button>
                  </div>
                </td>
              </tr>`;
      });

      var rangeCheckState = analyticsState.filterTableByRange ? 'checked' : '';
      content.innerHTML = `
            <div class="analytics-filter-controls">
              <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <input type="text" class="analytics-search-input" id="ana-post-search" placeholder="بحث بالعنوان أو الكود..." value="${escapeHTML(analyticsState.postsSearch)}">
                <select class="analytics-sort-select" id="ana-post-sort" onchange="changeAnalyticsPostsSort(this.value)">
                  <option value="period_visits" ${analyticsState.postsSort === 'period_visits' ? 'selected' : ''}>الأكثر زيارة في الفترة المحددة</option>
                  <option value="views" ${analyticsState.postsSort === 'views' ? 'selected' : ''}>الأعلى مشاهدة تراكمية (الكل)</option>
                  <option value="comments" ${analyticsState.postsSort === 'comments' ? 'selected' : ''}>الأكثر تفاعلاً (تعليقات)</option>
                  <option value="created_at" ${analyticsState.postsSort === 'created_at' ? 'selected' : ''}>الأحدث نشراً</option>
                </select>
              </div>
              <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <label style="font-size:13px; font-weight:600; color:var(--text-muted); cursor:pointer; display:flex; align-items:center; gap:6px;">
                  <input type="checkbox" id="ana-filter-by-range" ${rangeCheckState} onchange="toggleFilterTableByRange(this.checked)">
                  المقالات المنشورة في الفترة فقط
                </label>
                <button class="btn btn-secondary" onclick="exportAnalyticsPostsCSV()" style="padding:6px 12px; font-size:12.5px;">
                  <i data-lucide="download"></i> تصدير CSV
                </button>
              </div>
            </div>
            <div class="table-responsive">
              <table>
                <thead>
                  <tr>
                    <th style="width:45px; text-align:center;">#</th>
                    <th>الغلاف</th>
                    <th>عنوان المقال</th>
                    <th>القسم</th>
                    <th>زيارات الفترة (بشري)</th>
                    <th>إجمالي المشاهدات</th>
                    <th>التعليقات</th>
                    <th>الحالة</th>
                    <th>تاريخ النشر</th>
                    <th>إجراء</th>
                  </tr>
                </thead>
                <tbody>${rows || `<tr><td colspan="10"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد نتائج مطابقة</p></div></td></tr>`}</tbody>
              </table>
            </div>
            ${renderPagination(data.pagination)}`;
      refreshIcons();
      bindPagination(content, p => loadAnalyticsTopPosts(p));

      var searchInput = document.getElementById('ana-post-search');
      if (searchInput) {
        var debounceTimer;
        searchInput.addEventListener('input', e => {
          clearTimeout(debounceTimer);
          debounceTimer = setTimeout(() => {
            analyticsState.postsSearch = e.target.value.trim();
            analyticsState.postsPage = 1;
            loadAnalyticsTopPosts(1);
          }, 300);
        });
      }
    })
    .catch(() => { content.innerHTML = `<div class="error-msg">تعذّر جلب بيانات المقالات</div>`; });
}

function changeAnalyticsPostsSort(val) { analyticsState.postsSort = val; analyticsState.postsPage = 1; loadAnalyticsTopPosts(1); }
function toggleFilterTableByRange(checked) { analyticsState.filterTableByRange = checked; analyticsState.postsPage = 1; loadAnalyticsTopPosts(1); }

function exportAnalyticsPostsCSV() {
  var url = buildAnalyticsQuery('analytics_top_posts') + `&content_type=article&page=1&per_page=500&sort_by=${encodeURIComponent(analyticsState.postsSort)}&order=${encodeURIComponent(analyticsState.postsOrder)}`;
  if (analyticsState.postsSearch) url += `&search=${encodeURIComponent(analyticsState.postsSearch)}`;
  if (analyticsState.filterTableByRange) url += `&filter_date_range=1`;

  fetch(url).then(r => r.json()).then(data => {
    if (!data.success || !data.posts) { showToast('تعذر تصدير البيانات', 'error'); return; }
    var csv = '\uFEFFID,العنوان,القسم,زيارات_الفترة,الزوار_الفريدون,المشاهدات_التراكمية,التعليقات,الحالة,تاريخ_النشر\n';
    data.posts.forEach(p => {
      csv += `"${p.id}","${(p.title || '').replace(/"/g, '""')}","${(p.category_name || 'عام').replace(/"/g, '""')}",${p.period_visits || 0},${p.period_unique_visitors || 0},${p.views || 0},${p.comments_count || 0},"${p.status}","${p.created_at || ''}"\n`;
    });
    var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    var link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.setAttribute('download', `analytics_posts_${analyticsState.range}.csv`);
    document.body.appendChild(link); link.click(); document.body.removeChild(link);
    showToast('تم تصدير ملف CSV بنجاح');
  });
}

// ===== Tab 3: Shorts (Short Posts + Short Links) =====
function loadAnalyticsShortsTab() {
  var content = document.getElementById('analytics-tab-content');
  if (!content) return;
  content.innerHTML = '<div class="loader-shimmer" style="height:140px;"></div>';

  var url = buildAnalyticsQuery('analytics_shorts_report');
  if (analyticsState.shortsSearch) url += `&search=${encodeURIComponent(analyticsState.shortsSearch)}`;

  fetch(url, { cache: 'no-store' })
    .then(r => r.json())
    .then(data => {
      if (!data.success) { content.innerHTML = `<div class="error-msg">${escapeHTML(data.message || 'خطأ')}</div>`; return; }
      var s = data.summary || {};
      var spRows = (data.short_posts || []).map((p, idx) => {
        var img = p.image ? `<img class="thumb-preview" src="${p.image.startsWith('http') ? p.image : 'https://cdn.9sty.com/uploads/' + p.image}" width="44" height="32" style="border-radius:6px;object-fit:cover;">` : '—';
        return `
          <tr>
            <td>#${idx + 1}</td>
            <td>${img}</td>
            <td><code style="background:var(--brand-50); color:var(--brand-600); padding:2px 7px; border-radius:6px; font-weight:700;">/${escapeHTML(p.slug || '')}</code></td>
            <td style="font-weight:600; max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
              <a href="javascript:void(0)" onclick="urlEditShortPost(${p.id})">${escapeHTML(p.title || p.excerpt || 'بدون عنوان')}</a>
            </td>
            <td style="font-weight:800; color:#7c3aed;">${Number(p.period_visits || 0).toLocaleString('en')} <small style="color:var(--text-muted); font-weight:500;">(${Number(p.period_unique || 0)} زائر)</small></td>
            <td style="font-weight:700; color:var(--brand-600);">${Number(p.views || 0).toLocaleString('en')}</td>
            <td><span class="badge ${p.status}">${p.status === 'published' ? 'منشور' : p.status}</span></td>
            <td style="font-size:12px; color:var(--text-muted);">${escapeHTML((p.created_at || '').substring(0, 10))}</td>
            <td>
              <div class="table-actions">
                <a class="act-btn" href="https://9sty.com/${encodeURIComponent(p.slug || '')}" target="_blank" title="عرض"><i data-lucide="external-link"></i></a>
                <button class="act-btn" onclick="urlEditShortPost(${p.id})" title="تعديل"><i data-lucide="pencil"></i></button>
              </div>
            </td>
          </tr>`;
      }).join('');

      var slRows = (data.short_links || []).map((l, idx) => `
        <tr>
          <td>#${idx + 1}</td>
          <td><code style="background:var(--brand-50); color:var(--brand-600); padding:2px 8px; border-radius:6px; font-weight:700;">/s/${escapeHTML(l.short_code)}</code></td>
          <td style="max-width:280px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; direction:ltr; text-align:right;"><a href="${escapeHTML(l.destination_url)}" target="_blank" style="color:var(--info);">${escapeHTML(l.destination_url)}</a></td>
          <td style="font-weight:800; color:#0284c7;">${Number(l.period_clicks || 0).toLocaleString('en')} <small style="color:var(--text-muted); font-weight:500;">(${Number(l.period_unique_ips || 0)} IP)</small></td>
          <td style="font-weight:700; color:var(--brand-600);">${Number(l.total_clicks || 0).toLocaleString('en')}</td>
          <td style="font-size:12px; color:var(--text-muted);">${escapeHTML((l.created_at || '').substring(0, 10))}</td>
        </tr>`).join('');

      content.innerHTML = `
        <div class="analytics-summary-bar">
          <div class="analytics-stat-chip"><i data-lucide="zap" style="color:#7c3aed;"></i> المنشورات القصيرة: <strong>${Number(s.short_posts_count || 0)}</strong> (${Number(s.short_posts_period_visits || 0).toLocaleString('en')} زيارة بالفترة)</div>
          <div class="analytics-stat-chip"><i data-lucide="link-2" style="color:#0284c7;"></i> الروابط المختصرة: <strong>${Number(s.short_links_count || 0)}</strong> (${Number(s.short_links_period_clicks || 0).toLocaleString('en')} نقرة بالفترة)</div>
          <div class="analytics-stat-chip"><i data-lucide="eye" style="color:var(--brand-600);"></i> إجمالي مشاهدات الشورتس: <strong>${Number(s.short_posts_total_views || 0).toLocaleString('en')}</strong></div>
        </div>
        <div class="analytics-filter-controls">
          <input type="text" class="analytics-search-input" id="ana-shorts-search" placeholder="بحث في الشورتس أو الروابط المختصرة..." value="${escapeHTML(analyticsState.shortsSearch)}">
        </div>

        <h3 style="font-size:15px; font-weight:800; margin:10px 0 12px; display:flex; align-items:center; gap:8px;"><i data-lucide="zap" style="color:#7c3aed;width:17px;height:17px;"></i> المنشورات القصيرة (Short Posts)</h3>
        <div class="table-responsive" style="margin-bottom:26px;">
          <table>
            <thead><tr><th>#</th><th>الغلاف</th><th>الكود / Slug</th><th>العنوان / الوصف</th><th>زيارات الفترة</th><th>إجمالي المشاهدات</th><th>الحالة</th><th>التاريخ</th><th>إجراء</th></tr></thead>
            <tbody>${spRows || `<tr><td colspan="9"><div class="empty-state"><p>لا توجد منشورات قصيرة</p></div></td></tr>`}</tbody>
          </table>
        </div>

        <h3 style="font-size:15px; font-weight:800; margin:10px 0 12px; display:flex; align-items:center; gap:8px;"><i data-lucide="link-2" style="color:#0284c7;width:17px;height:17px;"></i> الروابط المختصرة (/s/code)</h3>
        <div class="table-responsive">
          <table>
            <thead><tr><th>#</th><th>الكود المختصر</th><th>الرابط المستهدف</th><th>نقرات الفترة (بشري)</th><th>إجمالي النقرات</th><th>تاريخ الإنشاء</th></tr></thead>
            <tbody>${slRows || `<tr><td colspan="6"><div class="empty-state"><p>لا توجد روابط مختصرة</p></div></td></tr>`}</tbody>
          </table>
        </div>`;
      refreshIcons();

      var sInp = document.getElementById('ana-shorts-search');
      if (sInp) {
        var dt;
        sInp.addEventListener('input', e => {
          clearTimeout(dt);
          dt = setTimeout(() => { analyticsState.shortsSearch = e.target.value.trim(); loadAnalyticsShortsTab(); }, 300);
        });
      }
    })
    .catch(() => { content.innerHTML = `<div class="error-msg">تعذّر جلب إحصائيات الشورتس</div>`; });
}

// ===== Tab 4: Banners (Per-Banner Report + Detailed Clicks Log) =====
function loadAnalyticsBannersTab() {
  var content = document.getElementById('analytics-tab-content');
  if (!content) return;
  if (analyticsState.bannersSubTab === 'clicks') {
    loadAnalyticsAdsTable(analyticsState.adsPage);
    return;
  }
  content.innerHTML = '<div class="loader-shimmer" style="height:140px;"></div>';

  fetch(buildAnalyticsQuery('analytics_banners_report'), { cache: 'no-store' })
    .then(r => r.json())
    .then(data => {
      if (!data.success) { content.innerHTML = `<div class="error-msg">${escapeHTML(data.message || 'خطأ')}</div>`; return; }
      var s = data.summary || {};
      var rows = (data.banners || []).map((b, idx) => {
        var img = b.image ? `<img class="thumb-preview" src="${escapeHTML(b.image)}" width="46" height="34" style="border-radius:6px;object-fit:cover;">` : '—';
        var typeBadge = b.type === 'custom'
          ? '<span class="badge active">بنر مخصص</span>'
          : '<span class="badge" style="background:#dbeafe;color:#1d4ed8;">JanaBio</span>';
        return `
          <tr>
            <td>#${idx + 1}</td>
            <td>${img}</td>
            <td>
              <div style="font-weight:700; color:var(--text);">${escapeHTML(b.name)}</div>
              <small style="color:var(--text-muted); font-family:monospace;">${escapeHTML(b.id)}</small>
            </td>
            <td>${typeBadge}</td>
            <td style="font-weight:800; color:#059669; font-size:15px;">${Number(b.period_clicks || 0).toLocaleString('en')}</td>
            <td>${Number(b.period_unique_ips || 0).toLocaleString('en')}</td>
            <td style="font-weight:700; color:var(--brand-600);">${Number(b.total_clicks || 0).toLocaleString('en')}</td>
            <td style="font-size:12px; color:var(--text-muted);"><i class="fa-solid fa-phone" style="font-size:12px;vertical-align:middle;"></i> ${Number(b.mobile_clicks || 0)} | <i class="fa-solid fa-desktop" style="font-size:12px;vertical-align:middle;"></i> ${Number(b.desktop_clicks || 0)}</td>
            <td style="font-size:12px; color:var(--text-muted); direction:ltr; text-align:right;">${escapeHTML((b.last_click || '—').substring(0, 16))}</td>
            <td>
              <button class="btn btn-secondary" style="padding:4px 10px; font-size:11.5px;" onclick="analyticsState.adsSourceFilter='${escapeJS(b.id)}'; analyticsState.bannersSubTab='clicks'; loadAnalyticsAdsTable(1);">
                سجل النقرات
              </button>
            </td>
          </tr>`;
      }).join('');

      content.innerHTML = `
        <div class="subtab-pills">
          <button class="subtab-pill active" onclick="analyticsState.bannersSubTab='summary'; loadAnalyticsBannersTab();">ملخص كل بنر (Banners)</button>
          <button class="subtab-pill" onclick="analyticsState.bannersSubTab='clicks'; loadAnalyticsAdsTable(1);">سجل النقرات التفصيلي</button>
        </div>
        <div class="analytics-summary-bar">
          <div class="analytics-stat-chip"><i data-lucide="image" style="color:#2563eb;"></i> عدد البنرات: <strong>${Number(s.total_banners || 0)}</strong></div>
          <div class="analytics-stat-chip"><i data-lucide="mouse-pointer-click" style="color:#059669;"></i> نقرات الفترة (بشري): <strong>${Number(s.period_clicks || 0).toLocaleString('en')}</strong></div>
          <div class="analytics-stat-chip"><i data-lucide="award" style="color:#d97706;"></i> أفضل بنر: <strong>${escapeHTML(s.top_banner || '—')}</strong></div>
          <div class="analytics-stat-chip"><i data-lucide="bar-chart" style="color:var(--brand-600);"></i> إجمالي النقرات: <strong>${Number(s.all_time_clicks || 0).toLocaleString('en')}</strong></div>
        </div>
        <div class="table-responsive">
          <table>
            <thead>
              <tr><th>#</th><th>الصورة</th><th>اسم البنر</th><th>النوع</th><th>نقرات الفترة</th><th>زوار فريدون</th><th>إجمالي النقرات</th><th>الأجهزة</th><th>آخر نقرة</th><th>التفاصيل</th></tr>
            </thead>
            <tbody>${rows || `<tr><td colspan="10"><div class="empty-state"><p>لا توجد بنرات مسجلة</p></div></td></tr>`}</tbody>
          </table>
        </div>`;
      refreshIcons();
    })
    .catch(() => { content.innerHTML = `<div class="error-msg">تعذّر تحميل تقرير البنرات</div>`; });
}

function loadAnalyticsAdsTable(page = 1) {
  analyticsState.adsPage = page;
  var content = document.getElementById('analytics-tab-content');
  if (!content) return;

  var url = buildAnalyticsQuery('analytics_promo_clicks') + `&page=${page}&per_page=15`;
  if (analyticsState.adsSearch) url += `&search=${encodeURIComponent(analyticsState.adsSearch)}`;
  if (analyticsState.adsSourceFilter) url += `&product_id=${encodeURIComponent(analyticsState.adsSourceFilter)}`;

  fetch(url, { cache: 'no-store' })
    .then(r => r.json())
    .then(data => {
      if (!data.success) { content.innerHTML = `<div class="error-msg">${escapeHTML(data.message || 'خطأ')}</div>`; return; }

      var summary = data.summary || { total_clicks: 0, distinct_sources: 0, distinct_ips: 0, top_source: '—' };
      var rows = (data.clicks || []).map(item => `
        <tr>
          <td style="color:var(--text-muted); font-weight:600;">#${item.id}</td>
          <td>
            <span class="ad-source-pill"><i data-lucide="tag"></i> ${escapeHTML(item.banner_name || item.product_id || '—')}</span>
            <div style="font-size:11px; color:var(--text-muted); margin-top:2px;">${escapeHTML(item.banner_type || '')} (${escapeHTML(item.product_id || '')})</div>
          </td>
          <td>${item.post_title ? `<a href="javascript:void(0)" onclick="urlEditPost(${item.post_id})" style="font-weight:600;">${escapeHTML(item.post_title)}</a>` : (item.post_id ? `#${item.post_id}` : '—')}</td>
          <td><span title="${escapeHTML(item.page_url || '')}" style="direction:ltr; display:inline-block; max-width:200px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${escapeHTML(item.page_url || '—')}</span></td>
          <td>${escapeHTML(item.device_type || '—')}</td>
          <td><span class="tracking-ip-badge">${escapeHTML(item.ip_hash ? item.ip_hash.substring(0, 12) + '…' : '—')}</span></td>
          <td><span class="tracking-time-badge">${escapeHTML(item.clicked_at || '—')}</span></td>
        </tr>`).join('');

      content.innerHTML = `
            <div class="subtab-pills">
              <button class="subtab-pill" onclick="analyticsState.bannersSubTab='summary'; analyticsState.adsSourceFilter=''; loadAnalyticsBannersTab();">ملخص كل بنر (Banners)</button>
              <button class="subtab-pill active" onclick="analyticsState.bannersSubTab='clicks'; loadAnalyticsAdsTable(1);">سجل النقرات التفصيلي</button>
            </div>
            <div class="analytics-summary-bar">
              <div class="analytics-stat-chip"><i data-lucide="mouse-pointer-click" style="color:#059669;"></i> نقرات الفترة: <strong>${summary.total_clicks.toLocaleString('en')}</strong></div>
              <div class="analytics-stat-chip"><i data-lucide="layers" style="color:#2563eb;"></i> بنرات تم النقر عليها: <strong>${summary.distinct_sources}</strong></div>
              <div class="analytics-stat-chip"><i data-lucide="users" style="color:#7c3aed;"></i> زوار فريدون (IP): <strong>${summary.distinct_ips.toLocaleString('en')}</strong></div>
              <div class="analytics-stat-chip"><i data-lucide="star" style="color:#d97706;"></i> الأبرز: <strong>${escapeHTML(summary.top_source || '—')}</strong></div>
            </div>
            <div class="analytics-filter-controls">
              <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <input type="text" class="analytics-search-input" id="ana-ads-search" placeholder="بحث باسم البنر، المقال، الجهاز..." value="${escapeHTML(analyticsState.adsSearch)}">
                <input type="text" class="analytics-search-input" id="ana-ads-source-filter" style="width:160px;" placeholder="معرف البنر..." value="${escapeHTML(analyticsState.adsSourceFilter)}">
                ${analyticsState.adsSourceFilter ? `<button class="btn btn-secondary" style="padding:6px 10px;font-size:12px;" onclick="analyticsState.adsSourceFilter=''; loadAnalyticsAdsTable(1);">إزالة الفلتر</button>` : ''}
              </div>
              <button class="btn btn-secondary" onclick="exportAnalyticsAdsCSV()" style="padding:6px 12px; font-size:12.5px;"><i data-lucide="download"></i> تصدير CSV</button>
            </div>
            <div class="table-responsive">
              <table>
                <thead><tr><th>#</th><th>البنر / المنتج</th><th>المقال</th><th>الصفحة</th><th>الجهاز</th><th>بصمة الزائر</th><th>وقت النقر</th></tr></thead>
                <tbody>${rows || `<tr><td colspan="7"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد نقرات مسجلة في هذه الفترة</p></div></td></tr>`}</tbody>
              </table>
            </div>
            ${renderPagination(data.pagination)}`;
      refreshIcons();
      bindPagination(content, p => loadAnalyticsAdsTable(p));

      var sInp = document.getElementById('ana-ads-search');
      if (sInp) {
        var dt1;
        sInp.addEventListener('input', e => {
          clearTimeout(dt1);
          dt1 = setTimeout(() => { analyticsState.adsSearch = e.target.value.trim(); loadAnalyticsAdsTable(1); }, 300);
        });
      }
      var srcInp = document.getElementById('ana-ads-source-filter');
      if (srcInp) {
        var dt2;
        srcInp.addEventListener('input', e => {
          clearTimeout(dt2);
          dt2 = setTimeout(() => { analyticsState.adsSourceFilter = e.target.value.trim(); loadAnalyticsAdsTable(1); }, 300);
        });
      }
    })
    .catch(() => { content.innerHTML = `<div class="error-msg">تعذّر جلب سجل نقرات البنرات</div>`; });
}

function exportAnalyticsAdsCSV() {
  var url = buildAnalyticsQuery('analytics_promo_clicks') + '&page=1&per_page=500';
  if (analyticsState.adsSearch) url += `&search=${encodeURIComponent(analyticsState.adsSearch)}`;
  if (analyticsState.adsSourceFilter) url += `&product_id=${encodeURIComponent(analyticsState.adsSourceFilter)}`;
  fetch(url, { cache: 'no-store' }).then(r => r.json()).then(data => {
    if (!data.success || !data.clicks) { showToast('تعذر تصدير البيانات', 'error'); return; }
    var csv = '\uFEFFID,البنر,المعرف,المقال,الصفحة,الجهاز,وقت_النقر\n';
    data.clicks.forEach(a => {
      csv += [a.id, a.banner_name, a.product_id, a.post_title || a.post_id, a.page_url, a.device_type, a.clicked_at].map(v => `"${String(v || '').replace(/"/g, '""')}"`).join(',') + '\n';
    });
    var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    var link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.setAttribute('download', `analytics_banners_${analyticsState.range}.csv`);
    document.body.appendChild(link); link.click(); document.body.removeChild(link);
    showToast('تم تصدير سجل البنرات بنجاح');
  });
}

// ===== Tab 5: Bots Monitoring & Malicious Bot Firewall =====
function loadAnalyticsBotsTab(page = 1) {
  analyticsState.botsPage = page;
  var content = document.getElementById('analytics-tab-content');
  if (!content) return;
  content.innerHTML = '<div class="loader-shimmer" style="height:160px;"></div>';

  var ovUrl = buildAnalyticsQuery('analytics_bots_overview');
  var logsUrl = buildAnalyticsQuery('analytics_bots_logs') + `&page=${page}&per_page=20&status=${encodeURIComponent(analyticsState.botsStatusFilter)}&search=${encodeURIComponent(analyticsState.botsSearch)}`;

  Promise.all([
    fetch(ovUrl, { cache: 'no-store' }).then(r => r.json()),
    fetch(logsUrl, { cache: 'no-store' }).then(r => r.json())
  ]).then(([ov, lg]) => {
    if (!ov.success) { content.innerHTML = `<div class="error-msg">${escapeHTML(ov.message || 'خطأ')}</div>`; return; }

    var st = ov.stats || {};
    var cfg = ov.settings || {};
    var botSummary = ov.bot_summary || [];
    var rules = ov.rules || [];
    var logs = (lg && lg.success && lg.logs) ? lg.logs : [];
    var pag = (lg && lg.pagination) ? lg.pagination : { page: 1, total_pages: 1 };

    var classLabel = {
      good_bot: '<span class="badge badge-bot-good">بوت موثوق</span>',
      suspicious_bot: '<span class="badge badge-bot-suspicious">مريب</span>',
      malicious_bot: '<span class="badge badge-bot-malicious">بوت خبيث</span>'
    };
    var catLabel = {
      search_engine: 'محرك بحث',
      social_preview: 'معاينة تواصل',
      ad_crawler: 'زاحف إعلانات',
      ai_scraper: 'سكرابر AI',
      seo_scraper: 'سكرابر SEO',
      cli_tool: 'أداة برمجية',
      headless_browser: 'متصفح آلي',
      security_scanner: 'فاحص ثغرات',
      spam_probe: 'محاولة اختراق/سبام',
      custom_block: 'حظر يدوي',
      unknown_bot: 'غير مصنف'
    };

    var summaryRows = botSummary.map(b => {
      var isBlocked = b.action_taken === 'blocked';
      var actionBadge = isBlocked
        ? '<span class="badge badge-bot-malicious">تم منعه (403)</span>'
        : '<span class="badge active">مسموح بالدخول</span>';
      var toggleAction = isBlocked ? 'allow' : 'block';
      var toggleLabel = isBlocked ? 'سماح' : 'منع هذا البوت';
      var toggleCls = isBlocked ? 'btn-secondary' : 'danger';
      return `
        <tr>
          <td style="font-weight:700;">${escapeHTML(b.bot_name)}</td>
          <td>${escapeHTML(catLabel[b.bot_category] || b.bot_category)}</td>
          <td>${classLabel[b.classification] || escapeHTML(b.classification)}</td>
          <td>${actionBadge}</td>
          <td style="font-weight:800;">${Number(b.hits).toLocaleString('en')}</td>
          <td>${Number(b.unique_ips).toLocaleString('en')}</td>
          <td style="direction:ltr; text-align:right; max-width:200px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${escapeHTML(b.sample_uri || '/')}</td>
          <td style="font-size:12px; color:var(--text-muted); direction:ltr; text-align:right;">${escapeHTML((b.last_seen || '').substring(0, 16))}</td>
          <td>
            <button class="act-btn ${toggleCls}" style="width:auto; padding:4px 10px; font-size:11.5px;" onclick="quickBotRule('bot_name', '${escapeJS(b.bot_name)}', '${toggleAction}')">
              ${toggleLabel}
            </button>
          </td>
        </tr>`;
    }).join('');

    var logRows = logs.map(l => {
      var isBlocked = l.action_taken === 'blocked';
      return `
        <tr>
          <td style="color:var(--text-muted);">#${l.id}</td>
          <td style="font-weight:700;">${escapeHTML(l.bot_name)}<div>${classLabel[l.classification] || ''}</div></td>
          <td>${isBlocked ? '<span class="badge badge-bot-malicious">محظور 403</span>' : '<span class="badge active">مسموح</span>'}</td>
          <td>
            <span class="tracking-ip-badge">${escapeHTML(l.ip_address)}</span>
            <button class="act-btn del" style="padding:2px 6px; font-size:11px; margin-right:4px;" title="حظر هذا IP" onclick="quickBotRule('ip', '${escapeJS(l.ip_address)}', 'block')">حظر IP</button>
          </td>
          <td style="direction:ltr; text-align:right; max-width:200px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="${escapeHTML(l.request_uri || '')}">${escapeHTML(l.request_uri || '/')}</td>
          <td style="font-size:12px; color:var(--text-muted);">${escapeHTML(l.block_reason || '—')}</td>
          <td><span class="tracking-time-badge">${escapeHTML((l.created_at || '').substring(0, 19))}</span></td>
          <td><details><summary style="cursor:pointer; font-size:12px;">عرض UA</summary><small style="direction:ltr; display:block; max-width:300px; overflow-wrap:anywhere;">${escapeHTML(l.user_agent || '')}</small></details></td>
        </tr>`;
    }).join('');

    var ruleRows = rules.map(r => `
      <tr>
        <td><span class="badge">${r.rule_type === 'ip' ? 'عنوان IP' : (r.rule_type === 'bot_name' ? 'اسم البوت' : 'User-Agent')}</span></td>
        <td style="direction:ltr; text-align:right; font-weight:700;"><code>${escapeHTML(r.pattern)}</code></td>
        <td>${r.action === 'block' ? '<span class="badge badge-bot-malicious">منع (403)</span>' : '<span class="badge active">سماح</span>'}</td>
        <td>${escapeHTML(r.note || '—')}</td>
        <td style="font-weight:700;">${Number(r.hits || 0).toLocaleString('en')}</td>
        <td>
          <button class="act-btn" onclick="toggleBotRule(${r.id}, ${r.is_active == 1 ? 0 : 1})" title="${r.is_active == 1 ? 'تعطيل' : 'تفعيل'}">
            <span class="badge ${r.is_active == 1 ? 'active' : 'inactive'}">${r.is_active == 1 ? 'مفعل' : 'معطل'}</span>
          </button>
        </td>
        <td><button class="act-btn del" onclick="deleteBotRule(${r.id})" title="حذف"><i data-lucide="trash-2"></i></button></td>
      </tr>`).join('');

    var subTab = analyticsState.botsSubTab || 'summary';

    content.innerHTML = `
      <div class="analytics-summary-bar">
        <div class="analytics-stat-chip"><i data-lucide="bot" style="color:#2563eb;"></i> إجمالي دخول البوتات: <strong>${Number(st.total_hits || 0).toLocaleString('en')}</strong></div>
        <div class="analytics-stat-chip"><i data-lucide="check-circle-2" style="color:#059669;"></i> بوتات موثوقة مسموحة: <strong>${Number(st.good_hits || 0).toLocaleString('en')}</strong></div>
        <div class="analytics-stat-chip"><i data-lucide="shield-ban" style="color:#dc2626;"></i> بوتات خبيثة تم منعها: <strong style="color:#dc2626;">${Number(st.blocked_hits || 0).toLocaleString('en')}</strong></div>
        <div class="analytics-stat-chip"><i data-lucide="lock" style="color:#d97706;"></i> قواعد الحظر النشطة: <strong>${Number(st.active_rules || 0)}</strong></div>
      </div>

      <div class="firewall-settings-card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
          <h3 style="font-size:15px; font-weight:800; margin:0; display:flex; align-items:center; gap:8px;">
            <i data-lucide="shield" style="color:var(--brand-600); width:18px; height:18px;"></i>
            إعدادات جدار حماية البوتات (Bot Firewall)
          </h3>
          <button class="btn" style="padding:7px 14px; font-size:12.5px;" onclick="saveBotFirewallSettings()">
            <i data-lucide="save"></i> حفظ إعدادات الحماية
          </button>
        </div>
        <div class="firewall-toggles-grid">
          <label class="firewall-toggle-item">
            <span>تفعيل نظام تصفية وحماية البوتات</span>
            <input type="checkbox" id="fw-enabled" ${cfg.bot_guard_enabled === '1' ? 'checked' : ''}>
          </label>
          <label class="firewall-toggle-item">
            <span>منع البوتات الخبيثة والأدوات (403)</span>
            <input type="checkbox" id="fw-block-malicious" ${cfg.bot_block_malicious === '1' ? 'checked' : ''}>
          </label>
          <label class="firewall-toggle-item">
            <span>منع بوتات السكرابينغ و AI (Ahrefs, GPTBot...)</span>
            <input type="checkbox" id="fw-block-scrapers" ${cfg.bot_block_scrapers === '1' ? 'checked' : ''}>
          </label>
          <label class="firewall-toggle-item">
            <span>حظر تلقائي للـ IP عند فحص الثغرات (.env, wp-login)</span>
            <input type="checkbox" id="fw-auto-probe" ${cfg.bot_auto_block_on_probe === '1' ? 'checked' : ''}>
          </label>
          <div class="firewall-toggle-item" style="cursor:default;">
            <span>الحد الأقصى للطلبات/دقيقة للـ IP:</span>
            <input type="number" id="fw-rate-limit" value="${escapeHTML(cfg.bot_rate_limit_per_min || '90')}" min="0" max="2000" style="width:76px; padding:4px 8px; border:1px solid var(--border); border-radius:6px; background:var(--surface-2); color:var(--text); text-align:center;">
          </div>
        </div>
      </div>

      <div class="subtab-pills">
        <button class="subtab-pill ${subTab === 'summary' ? 'active' : ''}" onclick="analyticsState.botsSubTab='summary'; loadAnalyticsBotsTab(1);">ملخص البوتات (${botSummary.length})</button>
        <button class="subtab-pill ${subTab === 'logs' ? 'active' : ''}" onclick="analyticsState.botsSubTab='logs'; loadAnalyticsBotsTab(1);">سجل الدخول المباشر</button>
        <button class="subtab-pill ${subTab === 'rules' ? 'active' : ''}" onclick="analyticsState.botsSubTab='rules'; loadAnalyticsBotsTab(1);">قواعد المنع والسماح (${rules.length})</button>
      </div>

      <div id="bots-sub-summary" style="display:${subTab === 'summary' ? 'block' : 'none'};">
        <div class="table-responsive">
          <table>
            <thead><tr><th>اسم البوت</th><th>التصنيف</th><th>الخطورة</th><th>الإجراء</th><th>عدد الزيارات</th><th>IPs فريدة</th><th>مثال مسار</th><th>آخر ظهور</th><th>تحكم</th></tr></thead>
            <tbody>${summaryRows || `<tr><td colspan="9"><div class="empty-state"><p>لم تدخل أي بوتات في هذه الفترة</p></div></td></tr>`}</tbody>
          </table>
        </div>
      </div>

      <div id="bots-sub-logs" style="display:${subTab === 'logs' ? 'block' : 'none'};">
        <div class="analytics-filter-controls">
          <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <input type="text" class="analytics-search-input" id="ana-bots-search" placeholder="بحث باسم البوت، IP، أو الرابط..." value="${escapeHTML(analyticsState.botsSearch)}">
            <select class="analytics-sort-select" onchange="analyticsState.botsStatusFilter=this.value; loadAnalyticsBotsTab(1);">
              <option value="" ${analyticsState.botsStatusFilter === '' ? 'selected' : ''}>كل البوتات</option>
              <option value="blocked" ${analyticsState.botsStatusFilter === 'blocked' ? 'selected' : ''}>البوتات المحظورة فقط (403)</option>
              <option value="allowed" ${analyticsState.botsStatusFilter === 'allowed' ? 'selected' : ''}>البوتات المسموحة فقط</option>
              <option value="malicious_bot" ${analyticsState.botsStatusFilter === 'malicious_bot' ? 'selected' : ''}>تصنيف: خبيثة</option>
              <option value="good_bot" ${analyticsState.botsStatusFilter === 'good_bot' ? 'selected' : ''}>تصنيف: موثوقة</option>
            </select>
          </div>
        </div>
        <div class="table-responsive">
          <table>
            <thead><tr><th>#</th><th>البوت</th><th>الحالة</th><th>عنوان IP</th><th>المسار المطلوب</th><th>السبب</th><th>الوقت</th><th>User-Agent</th></tr></thead>
            <tbody>${logRows || `<tr><td colspan="8"><div class="empty-state"><p>لا توجد سجلات مطابقة</p></div></td></tr>`}</tbody>
          </table>
        </div>
        ${renderPagination(pag)}
      </div>

      <div id="bots-sub-rules" style="display:${subTab === 'rules' ? 'block' : 'none'};">
        <form onsubmit="submitBotRuleForm(event)" style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:16px; padding:14px; background:var(--surface-2); border:1px solid var(--border); border-radius:10px;">
          <select id="rule-type" class="analytics-sort-select">
            <option value="ip">حظر/سماح IP</option>
            <option value="ua_pattern">كلمة في User-Agent</option>
            <option value="bot_name">اسم البوت</option>
          </select>
          <input type="text" id="rule-pattern" class="analytics-search-input" placeholder="مثال: 1.2.3.4 أو Bytespider" required>
          <select id="rule-action" class="analytics-sort-select">
            <option value="block">منع الدخول (Block 403)</option>
            <option value="allow">سماح (Allow)</option>
          </select>
          <input type="text" id="rule-note" class="analytics-search-input" style="width:180px;" placeholder="سبب أو ملاحظة (اختياري)">
          <button type="submit" class="btn" style="padding:8px 16px;"><i data-lucide="plus"></i> إضافة قاعدة</button>
        </form>
        <div class="table-responsive">
          <table>
            <thead><tr><th>النوع</th><th>القيمة / النمط</th><th>الإجراء</th><th>ملاحظة</th><th>مرات التطبيق</th><th>الحالة</th><th>حذف</th></tr></thead>
            <tbody>${ruleRows || `<tr><td colspan="7"><div class="empty-state"><p>لا توجد قواعد مخصصة بعد</p></div></td></tr>`}</tbody>
          </table>
        </div>
      </div>`;

    refreshIcons();
    bindPagination(content, p => loadAnalyticsBotsTab(p));

    var bSearch = document.getElementById('ana-bots-search');
    if (bSearch) {
      var bTimer;
      bSearch.addEventListener('input', e => {
        clearTimeout(bTimer);
        bTimer = setTimeout(() => { analyticsState.botsSearch = e.target.value.trim(); loadAnalyticsBotsTab(1); }, 300);
      });
    }
  }).catch(() => { content.innerHTML = `<div class="error-msg">تعذّر تحميل بيانات البوتات والحماية</div>`; });
}

function saveBotFirewallSettings() {
  var fd = new FormData();
  fd.append('bot_guard_enabled', document.getElementById('fw-enabled')?.checked ? '1' : '0');
  fd.append('bot_block_malicious', document.getElementById('fw-block-malicious')?.checked ? '1' : '0');
  fd.append('bot_block_scrapers', document.getElementById('fw-block-scrapers')?.checked ? '1' : '0');
  fd.append('bot_auto_block_on_probe', document.getElementById('fw-auto-probe')?.checked ? '1' : '0');
  fd.append('bot_rate_limit_per_min', document.getElementById('fw-rate-limit')?.value || '90');

  fetch('api.php?action=save_bot_settings', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => showToast(d.message || 'تم الحفظ', d.success ? 'success' : 'error'));
}

function quickBotRule(ruleType, pattern, action) {
  var fd = new FormData();
  fd.append('rule_type', ruleType);
  fd.append('pattern', pattern);
  fd.append('rule_action', action);
  fd.append('note', action === 'block' ? 'حظر يدوي من لوحة التحكم' : 'سماح يدوي من لوحة التحكم');
  fetch('api.php?action=save_bot_rule', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || 'تم التحديث', d.success ? 'success' : 'error');
      if (d.success) loadAnalyticsBotsTab(analyticsState.botsPage);
    });
}

function submitBotRuleForm(e) {
  e.preventDefault();
  var fd = new FormData();
  fd.append('rule_type', document.getElementById('rule-type').value);
  fd.append('pattern', document.getElementById('rule-pattern').value.trim());
  fd.append('rule_action', document.getElementById('rule-action').value);
  fd.append('note', document.getElementById('rule-note').value.trim());
  fetch('api.php?action=save_bot_rule', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || 'تم الحفظ', d.success ? 'success' : 'error');
      if (d.success) { analyticsState.botsSubTab = 'rules'; loadAnalyticsBotsTab(1); }
    });
}

function toggleBotRule(id, isActive) {
  var fd = new FormData();
  fd.append('id', id);
  fd.append('is_active', isActive);
  fetch('api.php?action=toggle_bot_rule', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => { showToast(d.message || 'تم'); loadAnalyticsBotsTab(1); });
}

function deleteBotRule(id) {
  if (!confirm('هل تريد حذف هذه القاعدة؟')) return;
  var fd = new FormData();
  fd.append('id', id);
  fetch('api.php?action=delete_bot_rule', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => { showToast(d.message || 'تم الحذف'); loadAnalyticsBotsTab(1); });
}

// ===== Tab 6: Human Visitors & Sources Log =====
function loadAnalyticsVisitsTable(page = 1) {
  analyticsState.visitsPage = page;
  var content = document.getElementById('analytics-tab-content');
  if (!content) return;

  var url = buildAnalyticsQuery('analytics_news_tracking') + `&page=${page}&per_page=15`;
  if (analyticsState.visitsSearch) url += `&search=${encodeURIComponent(analyticsState.visitsSearch)}`;
  if (analyticsState.visitsTypeFilter) url += `&page_type=${encodeURIComponent(analyticsState.visitsTypeFilter)}`;

  var typeLabels = {
    home: '<span class="badge" style="background:#dbeafe;color:#1d4ed8;">الرئيسية</span>',
    article: '<span class="badge" style="background:#fef3c7;color:#b45309;">مقال</span>',
    short_post: '<span class="badge" style="background:#ede9fe;color:#7c3aed;">شورت</span>',
    short_link: '<span class="badge" style="background:#e0f2fe;color:#0369a1;">رابط مختصر</span>',
    category: '<span class="badge">قسم</span>',
    other: '<span class="badge">أخرى</span>'
  };

  fetch(url, { cache: 'no-store' })
    .then(r => r.json())
    .then(data => {
      if (!data.success) { content.innerHTML = `<div class="error-msg">${escapeHTML(data.message || 'خطأ')}</div>`; return; }

      var summary = data.summary || { total_visits: 0, unique_visitors: 0, distinct_countries: 0, distinct_ips: 0 };
      var rows = (data.visits || []).map(item => `
        <tr>
          <td style="color:var(--text-muted);">#${item.id}</td>
          <td>${typeLabels[item.page_type] || escapeHTML(item.page_type)}</td>
          <td style="max-width:250px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
            ${item.post_title ? `<a href="javascript:void(0)" onclick="urlEditPost(${item.post_id})" style="font-weight:600;">${escapeHTML(item.post_title)}</a>` : `<span style="direction:ltr;display:inline-block;">${escapeHTML(item.page_url || '/')}</span>`}
          </td>
          <td>${escapeHTML(item.source_domain || 'direct')}</td>
          <td>${item.country ? `${escapeHTML(item.country)}${item.city ? ' - ' + escapeHTML(item.city) : ''}` : '—'}</td>
          <td>${escapeHTML(item.device_type || '—')} • <small style="color:var(--text-muted);">${escapeHTML(item.browser || '')}</small></td>
          <td><span class="tracking-ip-badge">${escapeHTML(item.ip_address || '—')}</span></td>
          <td><span class="tracking-time-badge">${escapeHTML(item.visited_at || '—')}</span></td>
        </tr>`).join('');

      content.innerHTML = `
            <div class="analytics-summary-bar">
              <div class="analytics-stat-chip"><i data-lucide="users" style="color:#2563eb;"></i> الزوار الفريدون: <strong>${Number(summary.unique_visitors || 0).toLocaleString('en')}</strong></div>
              <div class="analytics-stat-chip"><i data-lucide="footprints" style="color:var(--brand-600);"></i> إجمالي الزيارات: <strong>${Number(summary.total_visits || 0).toLocaleString('en')}</strong></div>
              <div class="analytics-stat-chip"><i data-lucide="globe" style="color:#059669;"></i> الدول: <strong>${Number(summary.distinct_countries || 0)}</strong></div>
            </div>
            <div class="analytics-filter-controls">
              <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <input type="text" class="analytics-search-input" id="ana-visits-search" placeholder="بحث بالصفحة، المصدر، الدولة، IP..." value="${escapeHTML(analyticsState.visitsSearch)}">
                <select class="analytics-sort-select" onchange="analyticsState.visitsTypeFilter=this.value; loadAnalyticsVisitsTable(1);">
                  <option value="" ${analyticsState.visitsTypeFilter === '' ? 'selected' : ''}>كل الصفحات</option>
                  <option value="home" ${analyticsState.visitsTypeFilter === 'home' ? 'selected' : ''}>الرئيسية</option>
                  <option value="article" ${analyticsState.visitsTypeFilter === 'article' ? 'selected' : ''}>المقالات</option>
                  <option value="short_post" ${analyticsState.visitsTypeFilter === 'short_post' ? 'selected' : ''}>المنشورات القصيرة</option>
                  <option value="short_link" ${analyticsState.visitsTypeFilter === 'short_link' ? 'selected' : ''}>الروابط المختصرة</option>
                  <option value="category" ${analyticsState.visitsTypeFilter === 'category' ? 'selected' : ''}>الأقسام</option>
                </select>
              </div>
              <button class="btn btn-secondary" onclick="exportAnalyticsVisitsCSV()" style="padding:6px 12px; font-size:12.5px;"><i data-lucide="download"></i> تصدير CSV</button>
            </div>
            <div class="table-responsive">
              <table>
                <thead><tr><th>#</th><th>النوع</th><th>الصفحة / المقال</th><th>المصدر</th><th>الدولة</th><th>الجهاز والمتصفح</th><th>IP</th><th>الوقت</th></tr></thead>
                <tbody>${rows || `<tr><td colspan="8"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد زيارات مسجلة في هذه الفترة بعد</p></div></td></tr>`}</tbody>
              </table>
            </div>
            ${renderPagination(data.pagination)}`;
      refreshIcons();
      bindPagination(content, p => loadAnalyticsVisitsTable(p));

      var vInp = document.getElementById('ana-visits-search');
      if (vInp) {
        var dt;
        vInp.addEventListener('input', e => {
          clearTimeout(dt);
          dt = setTimeout(() => { analyticsState.visitsSearch = e.target.value.trim(); loadAnalyticsVisitsTable(1); }, 300);
        });
      }
    })
    .catch(() => { content.innerHTML = `<div class="error-msg">تعذّر جلب سجل الزيارات</div>`; });
}

function exportAnalyticsVisitsCSV() {
  var url = buildAnalyticsQuery('analytics_news_tracking') + '&page=1&per_page=500';
  if (analyticsState.visitsSearch) url += `&search=${encodeURIComponent(analyticsState.visitsSearch)}`;
  if (analyticsState.visitsTypeFilter) url += `&page_type=${encodeURIComponent(analyticsState.visitsTypeFilter)}`;
  fetch(url).then(r => r.json()).then(data => {
    if (!data.success || !data.visits) { showToast('تعذر التصدير', 'error'); return; }
    var csv = '\uFEFFID,النوع,الصفحة,المقال,المصدر,الدولة,الجهاز,المتصفح,IP,الوقت\n';
    data.visits.forEach(v => {
      csv += [v.id, v.page_type, v.page_url, v.post_title, v.source_domain, v.country, v.device_type, v.browser, v.ip_address, v.visited_at].map(x => `"${String(x || '').replace(/"/g, '""')}"`).join(',') + '\n';
    });
    var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    var link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.setAttribute('download', `analytics_visitors_${analyticsState.range}.csv`);
    document.body.appendChild(link); link.click(); document.body.removeChild(link);
    showToast('تم تصدير سجل الزوار بنجاح');
  });
}

// ===== Tab 7: Categories Performance =====
function loadAnalyticsCategoriesTable() {
  var content = document.getElementById('analytics-tab-content');
  if (!content) return;

  fetch('api.php?action=analytics_categories_table', { cache: 'no-store' })
    .then(r => r.json())
    .then(data => {
      if (!data.success) { content.innerHTML = `<div class="error-msg">${escapeHTML(data.message || 'خطأ')}</div>`; return; }
      var rows = (data.categories || []).map(c => {
        var headerBadge = c.show_in_header != 0 ? '<span class="badge active">ظاهر بالهيدر</span>' : '<span class="badge inactive">مخفي</span>';
        return `
              <tr>
                <td style="font-weight:700;">#${c.id}</td>
                <td style="font-weight:700; color:var(--text);">${escapeHTML(c.name)}</td>
                <td><code style="font-size:12px; color:var(--text-muted);">/${escapeHTML(c.slug)}</code></td>
                <td style="font-weight:700; color:var(--brand-600);">${Number(c.posts_count || 0).toLocaleString('en')}</td>
                <td style="font-weight:800; color:#2563eb;">${Number(c.visits_7d || 0).toLocaleString('en')}</td>
                <td style="font-weight:700; color:#4f46e5;">${Number(c.total_views || 0).toLocaleString('en')}</td>
                <td style="font-weight:600; color:var(--text-muted);">${Number(c.avg_views || 0).toLocaleString('en')}</td>
                <td style="font-weight:700; color:#e11d48;">${Number(c.comments_count || 0).toLocaleString('en')}</td>
                <td>${headerBadge}</td>
                <td><span class="badge ${c.status}">${c.status === 'active' ? 'نشط' : 'معطل'}</span></td>
              </tr>`;
      }).join('');

      content.innerHTML = `
            <div class="table-responsive">
              <table>
                <thead>
                  <tr>
                    <th>ID</th><th>اسم القسم</th><th>الرابط (Slug)</th><th>عدد المقالات</th>
                    <th>زيارات 7 أيام</th><th>إجمالي المشاهدات</th><th>متوسط المشاهدات</th><th>التعليقات</th><th>الهيدر</th><th>الحالة</th>
                  </tr>
                </thead>
                <tbody>${rows || `<tr><td colspan="10"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد أقسام</p></div></td></tr>`}</tbody>
              </table>
            </div>`;
      refreshIcons();
    })
    .catch(() => { content.innerHTML = `<div class="error-msg">تعذّر جلب إحصائيات الأقسام</div>`; });
}

// ---------- Posts ----------
var postsState = { page: 1, search: '', status: '', category_id: '', selectedIds: new Set() };
var postsSearchTimer = null;

function copyPostShortUrl(code) {
  const url = 'https://9sty.com/s/' + encodeURIComponent(code);
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(url).then(() => showToast('تم نسخ الرابط المختصر: ' + url));
  } else {
    const inp = document.createElement('input');
    document.body.appendChild(inp);
    inp.value = url;
    inp.select();
    document.execCommand('copy');
    document.body.removeChild(inp);
    showToast('تم نسخ الرابط المختصر: ' + url);
  }
}

function updatePostsBulkBar() {
  const bar = document.getElementById('posts-bulk-bar');
  const cntEl = document.getElementById('posts-selected-count');
  const n = postsState.selectedIds.size;
  if (bar) bar.style.display = n > 0 ? 'inline-flex' : 'none';
  if (cntEl) cntEl.textContent = String(n);
}

function toggleSelectAllPosts(master) {
  document.querySelectorAll('.post-row-check').forEach(cb => {
    cb.checked = master.checked;
    const id = parseInt(cb.value, 10);
    if (master.checked) postsState.selectedIds.add(id);
    else postsState.selectedIds.delete(id);
  });
  updatePostsBulkBar();
}

function toggleSelectPostRow(cb) {
  const id = parseInt(cb.value, 10);
  if (cb.checked) postsState.selectedIds.add(id);
  else postsState.selectedIds.delete(id);
  updatePostsBulkBar();
}

function bulkMovePostsToTrash() {
  const ids = Array.from(postsState.selectedIds);
  if (!ids.length) return;
  if (!confirm(`هل تريد نقل ${ids.length} مقال(ات) إلى سلة المهملات؟`)) return;
  const fd = new FormData();
  fd.append('ids', JSON.stringify(ids));
  fetch('api.php?action=bulk_delete_posts', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      if (d.success) {
        postsState.selectedIds.clear();
        showToast(d.message || 'تم النقل إلى سلة المهملات');
        renderPosts(document.getElementById('main-content'), postsState.page);
      } else {
        showToast(d.message || 'حدث خطأ', 'error');
      }
    });
}

function onPostsLiveSearch(val) {
  postsState.search = val;
  clearTimeout(postsSearchTimer);
  postsSearchTimer = setTimeout(() => {
    renderPosts(document.getElementById('main-content'), 1, true);
  }, 280);
}

function renderPosts(container, page = 1, keepSearchFocus = false) {
  postsState.page = page;
  if (!keepSearchFocus) {
    container.innerHTML = `
            <div class="card">
              <div class="loader-shimmer" style="width:40%; margin-bottom:16px;"></div>
              <div class="loader-shimmer" style="margin-bottom:10px;"></div>
              <div class="loader-shimmer" style="margin-bottom:10px;"></div>
            </div>`;
  }

  const params = new URLSearchParams({
    action: 'list_posts',
    page: String(page),
    per_page: '20',
    search: postsState.search,
    status: postsState.status,
    category_id: postsState.category_id
  });

  fetch(`api.php?${params.toString()}`)
    .then(r => r.json())
    .then(data => {
      if (!data.success) { container.innerHTML = `<div class="error-msg">${escapeHTML(data.message)}</div>`; return; }
      let rows = '';
      const statusMap = { published: 'منشور', draft: 'مسودة', archived: 'مؤرشف' };

      data.posts.forEach(p => {
        const img = p.image
          ? `<img class="thumb-preview" src="https://cdn.9sty.com/uploads/${p.image}" loading="lazy" decoding="async" width="52" height="36" alt="">`
          : `<span style="color:var(--text-faint); font-size:11px;">—</span>`;
        const viewBtn = p.slug
          ? `<a class="act-btn" href="https://9sty.com/${encodeURIComponent(p.slug)}" target="_blank" rel="noopener" title="عرض المقال على الموقع"><i data-lucide="external-link"></i></a>`
          : (p.short_code
            ? `<a class="act-btn" href="https://9sty.com/s/${encodeURIComponent(p.short_code)}" target="_blank" rel="noopener" title="عرض عبر الكود المختصر"><i data-lucide="external-link"></i></a>`
            : '');

        const scBadge = p.short_code
          ? `<div style="display:inline-flex;align-items:center;gap:5px;">
               <code style="background:var(--surface-2); padding:3px 8px; border-radius:6px; border:1px solid var(--border); font-size:12px; font-weight:700; color:var(--brand-600); letter-spacing:1px;">${escapeHTML(p.short_code)}</code>
               <button type="button" class="act-btn" onclick="copyPostShortUrl('${escapeJS(p.short_code)}')" title="نسخ https://9sty.com/s/${escapeHTML(p.short_code)}"><i data-lucide="copy" style="width:13px;height:13px;"></i></button>
             </div>`
          : `<span style="color:var(--text-faint); font-size:11px;">—</span>`;

        const checked = postsState.selectedIds.has(Number(p.id)) ? 'checked' : '';

        rows += `
                  <tr>
                    <td><input type="checkbox" class="post-row-check" value="${p.id}" ${checked} onchange="toggleSelectPostRow(this)"></td>
                    <td style="color:var(--text-muted); font-weight:600;">#${p.id}</td>
                    <td>${img}</td>
                    <td style="font-weight:600; max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${escapeHTML(p.title)}</td>
                    <td>${scBadge}</td>
                    <td>${escapeHTML(p.category_name || 'عام')}</td>
                    <td><span class="badge ${p.status}">${statusMap[p.status] || p.status}</span></td>
                    <td style="color:var(--text-muted); font-weight:600;">${p.views}</td>
                    <td>
                      <div class="table-actions">
                        ${viewBtn}
                        <button class="act-btn" onclick="urlEditPost(${p.id})" title="تعديل"><i data-lucide="pencil"></i></button>
                        <button class="act-btn del" onclick="deletePost(${p.id})" title="حذف"><i data-lucide="trash-2"></i></button>
                      </div>
                    </td>
                  </tr>`;
      });

      const catOpts = (data.categories || []).map(c =>
        `<option value="${c.id}" ${String(postsState.category_id) === String(c.id) ? 'selected' : ''}>${escapeHTML(c.name)}</option>`
      ).join('');

      container.innerHTML = `
                <div class="card">
                  <div class="card-header" style="flex-wrap:wrap;gap:12px;">
                    <h2>الأخبار والمقالات <span style="color:var(--text-muted); font-size:13px; font-weight:600;">(${data.pagination.total})</span></h2>
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                      <button type="button" id="posts-bulk-bar" class="btn btn-secondary" style="display:${postsState.selectedIds.size > 0 ? 'inline-flex' : 'none'};background:#fee2e2;color:#b91c1c;border-color:#fecaca;" onclick="bulkMovePostsToTrash()">
                        <i data-lucide="trash-2"></i> نقل للسلة (<span id="posts-selected-count">${postsState.selectedIds.size}</span>)
                      </button>
                      <button class="btn" onclick="urlNewPost()"><i data-lucide="plus"></i> خبر جديد</button>
                    </div>
                  </div>
                  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px;">
                    <input type="text" id="posts-live-search" class="form-control" style="flex:1;min-width:220px;" placeholder="بحث فوري بالعنوان أو الكود..." value="${escapeHTML(postsState.search)}" oninput="onPostsLiveSearch(this.value)">
                    <select class="form-control" style="width:auto;min-width:140px;" onchange="postsState.status=this.value;renderPosts(document.getElementById('main-content'),1)">
                      <option value="">كل الحالات</option>
                      <option value="published" ${postsState.status === 'published' ? 'selected' : ''}>منشور</option>
                      <option value="draft" ${postsState.status === 'draft' ? 'selected' : ''}>مسودة</option>
                      <option value="archived" ${postsState.status === 'archived' ? 'selected' : ''}>مؤرشف</option>
                    </select>
                    <select class="form-control" style="width:auto;min-width:150px;" onchange="postsState.category_id=this.value;renderPosts(document.getElementById('main-content'),1)">
                      <option value="">كل الأقسام</option>
                      ${catOpts}
                    </select>
                  </div>
                  <div class="table-responsive">
                    <table>
                      <thead><tr>
                        <th style="width:34px;"><input type="checkbox" onclick="toggleSelectAllPosts(this)"></th>
                        <th>ID</th><th>الغلاف</th><th>العنوان</th><th>Short Code</th>
                        <th>القسم</th><th>الحالة</th><th>المشاهدات</th><th>إجراءات</th>
                      </tr></thead>
                      <tbody>
                        ${rows || `<tr><td colspan="9"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد مقالات</p></div></td></tr>`}
                      </tbody>
                    </table>
                  </div>
                  ${renderPagination(data.pagination)}
                </div>`;

      if (keepSearchFocus) {
        const sInp = document.getElementById('posts-live-search');
        if (sInp) {
          sInp.focus();
          const len = sInp.value.length;
          sInp.setSelectionRange(len, len);
        }
      }
      refreshIcons();
      bindPagination(container, p => renderPosts(container, p));
    })
    .catch(() => { container.innerHTML = `<div class="error-msg">تعذّر الاتصال</div>`; });
}

// ---------- Short Posts (post_type = 'post') ----------
var shortPostsState = {
  page: 1,
  search: '',
  status: ''
};

function renderShortPosts(container, page = 1) {
  shortPostsState.page = page;
  container.innerHTML = `
    <div class="card">
      <div class="loader-shimmer" style="width:40%; margin-bottom:16px;"></div>
      <div class="loader-shimmer" style="margin-bottom:10px;"></div>
      <div class="loader-shimmer" style="margin-bottom:10px;"></div>
    </div>`;

  var params = new URLSearchParams({
    action: 'list_short_posts',
    page: page,
    per_page: 15
  });
  if (shortPostsState.search) params.append('search', shortPostsState.search);
  if (shortPostsState.status) params.append('status', shortPostsState.status);

  fetch('api.php?' + params.toString())
    .then(r => r.json())
    .then(data => {
      if (!data.success) {
        container.innerHTML = `<div class="error-msg">${escapeHTML(data.message || 'حدث خطأ أثناء جلب المنشورات')}</div>`;
        return;
      }

      var rows = '';
      data.posts.forEach(p => {
        var imgTag = p.image
          ? `<img class="thumb-preview" src="${p.image.startsWith('http') ? p.image : 'https://cdn.9sty.com/uploads/' + p.image}" loading="lazy" decoding="async" width="52" height="36" alt="" style="object-fit:cover; border-radius:6px;">`
          : `<span style="color:var(--text-faint); font-size:11px;">—</span>`;

        var slugCode = p.slug || '';
        var postUrl = 'https://9sty.com/' + encodeURIComponent(slugCode);

        var slugBadge = slugCode
          ? `<div style="display:inline-flex; align-items:center; gap:6px;">
               <span class="slug-badge-code">${escapeHTML(slugCode)}</span>
               <button class="act-btn" onclick="copyShortPostLink('${escapeJS(slugCode)}')" title="نسخ الرابط"><i data-lucide="copy" style="width:13px; height:13px;"></i></button>
             </div>`
          : `<span style="color:var(--text-faint); font-size:11px;">—</span>`;

        var viewBtn = slugCode
          ? `<a class="act-btn" href="${postUrl}" target="_blank" rel="noopener" title="عرض المنشور"><i data-lucide="external-link"></i></a>`
          : '';

        var statusMap = { published: 'منشور', draft: 'مسودة', archived: 'مؤرشف' };
        var descSnippet = p.excerpt || p.content || '';
        if (descSnippet.length > 95) descSnippet = descSnippet.substring(0, 95) + '...';

        var titleDisplay = p.title
          ? escapeHTML(p.title)
          : `<span style="color:var(--text-faint); font-style:italic; font-size:12px;">بدون عنوان</span>`;

        rows += `
          <tr>
            <td style="color:var(--text-muted); font-weight:600;">#${p.id}</td>
            <td>${imgTag}</td>
            <td>${slugBadge}</td>
            <td style="max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="${escapeHTML(p.excerpt || p.content || '')}">
              ${escapeHTML(descSnippet)}
            </td>
            <td style="font-weight:600; max-width:180px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
              <a href="javascript:void(0)" onclick="urlEditShortPost(${p.id})" style="color:var(--text);">${titleDisplay}</a>
            </td>
            <td>${escapeHTML(p.category_name || 'عام')}</td>
            <td><span class="badge ${p.status}">${statusMap[p.status] || p.status}</span></td>
            <td style="color:var(--text-muted); font-weight:600;">${p.views || 0}</td>
            <td style="color:var(--text-muted); font-size:12px; white-space:nowrap;">${(p.created_at || '').substring(0, 10)}</td>
            <td>
              <div class="table-actions">
                ${viewBtn}
                <button class="act-btn" onclick="urlEditShortPost(${p.id})" title="تعديل"><i data-lucide="pencil"></i></button>
                <button class="act-btn del" onclick="deleteShortPost(${p.id})" title="حذف"><i data-lucide="trash-2"></i></button>
              </div>
            </td>
          </tr>`;
      });

      container.innerHTML = `
        <div class="card">
          <div class="card-header" style="flex-wrap:wrap; gap:12px;">
            <div style="display:flex; align-items:center; gap:10px;">
              <h2>المنشورات القصيرة (Short Posts)</h2>
              <span class="badge" style="background:var(--brand-50); color:var(--brand-600); font-weight:700;">${data.pagination.total} منشور</span>
            </div>
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
              <input type="text" id="sp-search-input" class="form-control" style="width:200px; padding:7px 12px; font-size:13px;" placeholder="بحث بالكود أو النص..." value="${escapeHTML(shortPostsState.search)}" onkeydown="if(event.key==='Enter') applyShortPostsSearch()">
              <select id="sp-status-filter" class="form-control" style="width:130px; padding:7px 10px; font-size:13px;" onchange="applyShortPostsStatusFilter(this.value)">
                <option value="" ${shortPostsState.status === '' ? 'selected' : ''}>كل الحالات</option>
                <option value="published" ${shortPostsState.status === 'published' ? 'selected' : ''}>منشور</option>
                <option value="draft" ${shortPostsState.status === 'draft' ? 'selected' : ''}>مسودة</option>
                <option value="archived" ${shortPostsState.status === 'archived' ? 'selected' : ''}>مؤرشف</option>
              </select>
              <button class="btn btn-secondary" onclick="applyShortPostsSearch()" title="بحث"><i data-lucide="search"></i></button>
              <button class="btn" style="background:#ef4444;color:#fff;" onclick="openQuickYouTubeShortModal()"><i data-lucide="youtube"></i> + فيديو Shorts</button>
              <button class="btn" onclick="urlNewShortPost()"><i data-lucide="plus"></i> منشور قصير جديد</button>
            </div>
          </div>
          <div class="table-responsive">
            <table>
              <thead><tr>
                <th>ID</th><th>الغلاف</th><th>رمز الرابط (Slug)</th><th>الوصف (Description)</th>
                <th>العنوان</th><th>القسم</th><th>الحالة</th><th>المشاهدات</th><th>التاريخ</th><th>إجراءات</th>
              </tr></thead>
              <tbody>
                ${rows || `<tr><td colspan="10"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد منشورات قصيرة حالياً</p><button class="btn" onclick="urlNewShortPost()" style="margin-top:10px;"><i data-lucide="plus"></i> أضف أول منشور قصير</button></div></td></tr>`}
              </tbody>
            </table>
          </div>
          ${renderPagination(data.pagination)}
        </div>`;

      refreshIcons();
      bindPagination(container, p => renderShortPosts(container, p));
    })
    .catch(() => {
      container.innerHTML = `<div class="error-msg">تعذّر الاتصال بالسيرفر</div>`;
    });
}

function applyShortPostsSearch() {
  var input = document.getElementById('sp-search-input');
  shortPostsState.search = input ? input.value.trim() : '';
  renderShortPosts(document.getElementById('main-content'), 1);
}

function applyShortPostsStatusFilter(val) {
  shortPostsState.status = val;
  renderShortPosts(document.getElementById('main-content'), 1);
}

function populateShortPostCategories(selectedId) {
  var sel = document.getElementById('sp-category');
  if (!sel) return;
  sel.innerHTML = '<option value="">— عام / بدون قسم —</option>';
  categoriesList.forEach(c => {
    var isSel = (selectedId && c.id == selectedId) ? 'selected' : '';
    sel.innerHTML += `<option value="${c.id}" ${isSel}>${escapeHTML(c.name)}</option>`;
  });
}

// ---------- Full-page Short Post Editor (Like Article Editor) ----------
function urlEditShortPost(id) {
  loadShortPostEditor(id, true);
}

function urlNewShortPost() {
  loadShortPostEditor(null, true);
}

function openQuickYouTubeShortModal() {
  var existing = document.getElementById('modal-quick-yt-short');
  if (existing) existing.remove();

  var catOptions = '<option value="">— عام / بدون قسم —</option>' +
    categoriesList.map(c => `<option value="${c.id}">${escapeHTML(c.name)}</option>`).join('');

  var modal = document.createElement('div');
  modal.id = 'modal-quick-yt-short';
  modal.className = 'modal-overlay show';
  modal.style.cssText = 'position:fixed;inset:0;background:rgba(15,29,46,0.6);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;';
  modal.innerHTML = `
    <div class="card" style="width:100%;max-width:520px;max-height:92vh;overflow-y:auto;padding:20px;border-radius:16px;box-shadow:0 20px 50px rgba(0,0,0,0.3);">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
        <h3 style="margin:0;display:flex;align-items:center;gap:8px;font-size:17px;">
          <i data-lucide="youtube" style="color:#ef4444;"></i> إضافة فيديو YouTube Short سريع
        </h3>
        <button type="button" class="act-btn" onclick="document.getElementById('modal-quick-yt-short').remove()" title="إغلاق">×</button>
      </div>
      <p style="font-size:12.5px;color:var(--text-muted);margin:0 0 14px;line-height:1.6;">
        يكفي أن تضع رابط الفيديو ورابط المقال — سيقوم السيرفر تلقائياً بسحب <strong>العنوان والوصف والصورة المصغّرة</strong> من يوتيوب وعرض الفيديو داخل الريلز.
      </p>
      <form id="form-quick-yt-short" onsubmit="submitQuickYouTubeShort(event)">
        <div class="form-group">
          <label>رابط فيديو YouTube Shorts *</label>
          <div style="display:flex;gap:8px;">
            <input type="url" id="qyt-url" name="youtube_url" class="form-control" required style="direction:ltr;flex:1;" placeholder="https://youtube.com/shorts/XXXXXXX">
            <button type="button" class="btn btn-secondary" onclick="previewQuickYouTubeMeta(this)" style="white-space:nowrap;">جلب البيانات</button>
          </div>
        </div>
        <div id="qyt-preview-box" style="display:none;margin-bottom:14px;padding:10px;border:1px solid var(--border);border-radius:12px;background:var(--surface-2);">
          <div style="display:flex;gap:10px;align-items:flex-start;">
            <img id="qyt-prev-thumb" src="" alt="" style="width:92px;height:68px;object-fit:cover;border-radius:8px;flex-shrink:0;">
            <div style="flex:1;min-width:0;">
              <div id="qyt-prev-title" style="font-weight:800;font-size:13px;color:var(--text);margin-bottom:4px;"></div>
              <div id="qyt-prev-desc" style="font-size:11.5px;color:var(--text-muted);display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;"></div>
            </div>
          </div>
        </div>
        <div class="form-group">
          <label>رابط المقال الكامل المرتبط (زر «اقرأ المقال الكامل»)</label>
          <input type="url" id="qyt-target-url" name="target_url" class="form-control" style="direction:ltr;" placeholder="https://9sty.com/...">
        </div>
        <div class="form-group">
          <label>القسم (اختياري)</label>
          <select name="category_id" class="form-control">${catOptions}</select>
        </div>
        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:16px;">
          <button type="button" class="btn btn-secondary" onclick="document.getElementById('modal-quick-yt-short').remove()">إلغاء</button>
          <button type="submit" id="qyt-submit-btn" class="btn" style="background:#ef4444;color:#fff;"><i data-lucide="plus"></i> نشر الفيديو الآن</button>
        </div>
      </form>
    </div>`;
  document.body.appendChild(modal);
  refreshIcons();
}

function previewQuickYouTubeMeta(btn) {
  var url = (document.getElementById('qyt-url').value || '').trim();
  if (!url) { showToast('ضع رابط الفيديو أولاً', 'error'); return; }
  var orig = btn.innerHTML;
  btn.disabled = true;
  btn.textContent = 'جارٍ الجلب...';
  fetch('api.php?action=fetch_youtube_meta&url=' + encodeURIComponent(url))
    .then(r => r.json())
    .then(d => {
      btn.disabled = false;
      btn.innerHTML = orig;
      if (!d.success) { showToast(d.message || 'تعذر جلب البيانات', 'error'); return; }
      var box = document.getElementById('qyt-preview-box');
      if (box) box.style.display = 'block';
      document.getElementById('qyt-prev-thumb').src = d.thumbnail_url || '';
      document.getElementById('qyt-prev-title').textContent = d.title || '—';
      document.getElementById('qyt-prev-desc').textContent = d.description || '—';
      showToast('تم جلب بيانات الفيديو بنجاح!', 'success');
    })
    .catch(() => { btn.disabled = false; btn.innerHTML = orig; showToast('خطأ في الاتصال', 'error'); });
}

function submitQuickYouTubeShort(e) {
  e.preventDefault();
  var form = document.getElementById('form-quick-yt-short');
  var btn = document.getElementById('qyt-submit-btn');
  var fd = new FormData(form);
  fd.append('status', 'published');
  btn.disabled = true;
  btn.textContent = 'جارٍ النشر وجلب البيانات...';
  fetch('api.php?action=save_short_post', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      btn.disabled = false;
      btn.innerHTML = '<i data-lucide="plus"></i> نشر الفيديو الآن';
      refreshIcons();
      if (!d.success) { showToast(d.message || 'تعذر الحفظ', 'error'); return; }
      showToast('تم نشر فيديو YouTube Short بنجاح!', 'success');
      var m = document.getElementById('modal-quick-yt-short');
      if (m) m.remove();
      renderShortPosts(document.getElementById('main-content'), 1);
    })
    .catch(() => {
      btn.disabled = false;
      btn.innerHTML = '<i data-lucide="plus"></i> نشر الفيديو الآن';
      showToast('خطأ في الاتصال', 'error');
    });
}

function loadShortPostEditor(id, pushUrl = true) {
  closeMobileMenu();
  document.querySelectorAll('.nav-item').forEach(el => el.classList.remove('active'));
  var menu = document.getElementById('menu-shortposts');
  if (menu) menu.classList.add('active');
  syncActiveSidebarGroup(menu);
  if (pushUrl) {
    pushDashboardPath(id ? ('/dashbarod/posts/edit/' + id) : '/dashbarod/posts/create');
  }

  document.getElementById('page-title').textContent = id ? 'تعديل المنشور القصير #' + id : 'إضافة منشور قصير جديد (Short Post)';
  document.getElementById('page-subtitle').textContent = 'محرر المنشورات السريعة الاحترافي | محرر مرئي، كود HTML، صورة الغلاف، وبيانات Google SEO';

  var area = document.getElementById('main-content');
  area.innerHTML = `
    <form id="form-shortpost-full" class="post-editor-layout" onsubmit="saveShortPostFull(event)" enctype="multipart/form-data">
      <!-- Main Content Column -->
      <div class="post-editor-main">
        <div class="card editor-main-card">
          <input type="hidden" name="id" id="sp-post-id" value="${id || ''}">

          <!-- Slug Code Notice / Generator -->
          <div style="background:var(--brand-50); border:1px solid var(--brand-100); border-radius:10px; padding:12px 16px; margin-bottom:18px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
            <div style="display:flex; align-items:center; gap:8px;">
              <i data-lucide="link-2" style="color:var(--brand-600);"></i>
              <span style="font-weight:700; font-size:13px;">رمز الرابط الفريد (Slug Code):</span>
              <input type="text" name="slug" id="sp-slug" style="background:var(--surface); border:1px solid var(--brand-100); font-family:monospace; font-weight:700; color:var(--brand-600); font-size:14px; padding:4px 10px; border-radius:6px; letter-spacing:1px; width:140px; text-align:center; direction:ltr;" required placeholder="AjNz6hWej0" oninput="updateGooglePreview()">
              <button type="button" class="btn btn-secondary" onclick="generateNewShortPostSlug()" title="توليد رمز جديد" style="padding:4px 10px; font-size:12px;">
                <i data-lucide="refresh-cw"></i> كود جديد
              </button>
            </div>
            <div style="font-size:12.5px; color:var(--brand-600); font-weight:600; direction:ltr;">
              URL: https://9sty.com/<span id="sp-slug-preview">AjNz6hWej0</span>
            </div>
          </div>

          <!-- Title (اختياري) -->
          <div class="form-group title-form-group">
            <label for="sp-title" class="editor-label">عنوان المنشور <span class="label-hint">(اختياري — إذا تركته فارغاً سيتم اشتقاقه تلقائياً من المحتوى)</span></label>
            <input type="text" name="title" id="sp-title" class="form-control post-title-input" placeholder="اكتب عنواناً اختيارياً للمنشور..." autocomplete="off" oninput="handleShortPostTitleChange()">
          </div>

          <!-- Excerpt -->
          <div class="form-group excerpt-form-group">
            <label for="sp-excerpt" class="editor-label">مقتطف موجز <span class="label-hint">يظهر في الملخص ونتائج البحث ومواقع التواصل (اختياري)</span></label>
            <textarea name="excerpt" id="sp-excerpt" class="form-control post-excerpt-input" rows="2" placeholder="مقتطف قصير يلخص فكرة المنشور للقارئ..." oninput="updateGooglePreview()"></textarea>
          </div>

          <!-- Rich Content Editor with Visual & HTML Code Toggle -->
          <div class="form-group content-form-group">
            <div class="content-header-row">
              <label class="editor-label">محتوى وتفاصيل المنشور (Description / HTML) <span class="required-star">*</span></label>
              <div class="editor-mode-toggle">
                <button type="button" class="mode-btn active" id="btn-sp-mode-visual" onclick="setShortEditorMode('visual')">
                  <i data-lucide="edit-3"></i> محرر مرئي
                </button>
                <button type="button" class="mode-btn" id="btn-sp-mode-code" onclick="setShortEditorMode('code')">
                  <i data-lucide="code"></i> كود HTML
                </button>
              </div>
            </div>

            <div class="rich-editor-container" id="rich-editor-box">
              <!-- Professional Rich Editor Toolbar -->
              <div class="editor-toolbar" id="sp-editor-toolbar" role="toolbar" aria-label="أدوات تنسيق المحتوى">
                <!-- Headings Group: H1, H2, H3, P -->
                <div class="toolbar-group">
                  <button type="button" class="tb-btn tb-heading" data-command="formatBlock" data-value="H1" title="عنوان رئيسي (H1)"><span>H1</span></button>
                  <button type="button" class="tb-btn tb-heading" data-command="formatBlock" data-value="H2" title="عنوان فرعي (H2)"><span>H2</span></button>
                  <button type="button" class="tb-btn tb-heading" data-command="formatBlock" data-value="H3" title="عنوان ثانوي (H3)"><span>H3</span></button>
                  <button type="button" class="tb-btn tb-heading" data-command="formatBlock" data-value="P" title="فقرة عادية (P)"><span>P</span></button>
                </div>

                <div class="toolbar-divider"></div>

                <!-- Text Formatting: Bold, Italic, Underline, Strikethrough -->
                <div class="toolbar-group">
                  <button type="button" class="tb-btn" data-command="bold" title="خط عريض (Bold)"><i data-lucide="bold"></i></button>
                  <button type="button" class="tb-btn" data-command="italic" title="خط مائل (Italic)"><i data-lucide="italic"></i></button>
                  <button type="button" class="tb-btn" data-command="underline" title="تسطير (Underline)"><i data-lucide="underline"></i></button>
                  <button type="button" class="tb-btn" data-command="strikeThrough" title="يتوسطه خط (Strikethrough)"><i data-lucide="strikethrough"></i></button>
                </div>

                <div class="toolbar-divider"></div>

                <!-- Structure: Lists, Quote, HR -->
                <div class="toolbar-group">
                  <button type="button" class="tb-btn" data-command="insertUnorderedList" title="قائمة نقطية (List •)"><i data-lucide="list"></i></button>
                  <button type="button" class="tb-btn" data-command="insertOrderedList" title="قائمة مرقمة (Numbered List 1.)"><i data-lucide="list-ordered"></i></button>
                  <button type="button" class="tb-btn" data-command="formatBlock" data-value="BLOCKQUOTE" title="اقتباس متميز (Quote)"><i data-lucide="quote"></i></button>
                  <button type="button" class="tb-btn" data-command="insertHorizontalRule" title="خط فاصل أفقي (Divider)"><i data-lucide="minus"></i></button>
                </div>

                <div class="toolbar-divider"></div>

                <!-- Links: A Tag, Unlink -->
                <div class="toolbar-group">
                  <button type="button" class="tb-btn" id="tb-btn-sp-link" onclick="promptInsertShortLink()" title="إدراج رابط (Link a)"><i data-lucide="link"></i></button>
                  <button type="button" class="tb-btn" data-command="unlink" title="إزالة الرابط (Unlink)"><i data-lucide="unlink"></i></button>
                </div>

                <div class="toolbar-divider"></div>

                <!-- Alignment -->
                <div class="toolbar-group">
                  <button type="button" class="tb-btn" data-command="justifyRight" title="محاذاة لليمين"><i data-lucide="align-right"></i></button>
                  <button type="button" class="tb-btn" data-command="justifyCenter" title="توسيط النص"><i data-lucide="align-center"></i></button>
                  <button type="button" class="tb-btn" data-command="justifyLeft" title="محاذاة لليسار"><i data-lucide="align-left"></i></button>
                </div>

                <div class="toolbar-divider"></div>

                <!-- Utility: Clear formatting, Undo, Redo -->
                <div class="toolbar-group">
                  <button type="button" class="tb-btn" data-command="removeFormat" title="مسح التنسيق"><i data-lucide="eraser"></i></button>
                  <button type="button" class="tb-btn" data-command="undo" title="تراجع (Ctrl+Z)"><i data-lucide="undo"></i></button>
                  <button type="button" class="tb-btn" data-command="redo" title="إعادة (Ctrl+Y)"><i data-lucide="redo"></i></button>
                </div>
              </div>

              <!-- Visual Contenteditable Editor Surface -->
              <div id="sp-editor-surface" class="editor-surface" contenteditable="true" spellcheck="false" placeholder="اكتب تفاصيل ومحتوى المنشور القصير هنا بكل احترافية..."></div>

              <!-- Textarea Code (auto-synced) -->
              <textarea name="content" id="sp-content" class="editor-textarea-code" style="display:none;" required placeholder="اكتب كود HTML أو النص هنا..."></textarea>

              <!-- Status & Counters Footer -->
              <div class="editor-footer">
                <div class="editor-stats">
                  <span id="stat-sp-words"><i data-lucide="file-text"></i> <strong>0</strong> كلمة</span>
                  <span class="stat-sep">•</span>
                  <span id="stat-sp-chars"><strong>0</strong> حرف</span>
                  <span class="stat-sep">•</span>
                  <span id="stat-sp-reading-time"><i data-lucide="clock"></i> قراءة في <strong>1</strong> دقيقة</span>
                </div>
                <div class="editor-tip">
                  <span>يدعم كود <strong>HTML</strong> كاملاً مع المعاينة الحية والتنسيق</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Sidebar Column -->
      <div class="post-editor-sidebar">
        <!-- Publishing Settings Card -->
        <div class="card meta-card">
          <div class="card-header-clean">
            <div class="card-title-wrap">
              <i data-lucide="send" style="color:var(--brand-600);"></i>
              <h3>إعدادات النشر</h3>
            </div>
            <span class="badge published" id="sp-status-badge">منشور للعموم</span>
          </div>

          <div class="form-group" style="margin-top:14px;">
            <label for="sp-status" class="editor-label">حالة المنشور</label>
            <select name="status" id="sp-status" form="form-shortpost-full" class="form-control" onchange="updateShortStatusBadge(this.value)">
              <option value="published">منشور للعموم (Published)</option>
              <option value="draft">مسودة خاصة (Draft)</option>
              <option value="archived">مؤرشف (Archived)</option>
            </select>
          </div>

          <div class="form-group">
            <label for="sp-category" class="editor-label">القسم أو التصنيف <span class="label-hint">(اختياري)</span></label>
            <select name="category_id" id="sp-category" form="form-shortpost-full" class="form-control">
              <option value="">— عام / بدون قسم —</option>
            </select>
          </div>

          <div class="meta-actions">
            <button type="submit" form="form-shortpost-full" class="btn btn-primary-publish">
              <i data-lucide="check-circle"></i> حفظ ونشر المنشور
            </button>
            <button type="button" class="btn btn-secondary btn-cancel-edit" onclick="cancelShortPostEdit()">
              <i data-lucide="x"></i> إلغاء ورجوع
            </button>
          </div>
        </div>

        <!-- Featured Image Card with LIVE NATURAL SIZE PREVIEW -->
        <div class="card meta-card image-meta-card">
          <div class="card-header-clean">
            <div class="card-title-wrap">
              <i data-lucide="image" style="color:#2563eb;"></i>
              <h3>صورة المنشور (Image)</h3>
            </div>
          </div>

          <div class="image-upload-wrapper">
            <!-- Live Preview Container - natural size, tall images display tall -->
            <div id="sp-image-preview" class="post-image-preview-box" onclick="document.getElementById('sp-image').click()" title="اضغط لاختيار صورة">
              <div class="empty-image-placeholder" id="empty-sp-image-placeholder">
                <i data-lucide="image-plus"></i>
                <span>لا توجد صورة محددة بعد</span>
                <small>اسحب الصورة هنا أو اضغط للاختيار (تظهر بأبعادها الأصلية كاملة)</small>
              </div>
            </div>

            <!-- Upload Controls -->
            <div class="image-input-control">
              <input type="file" name="image" id="sp-image" form="form-shortpost-full" class="hidden-file-input" accept="image/jpeg,image/png,image/webp,image/gif">
              <button type="button" class="btn-upload-trigger" onclick="document.getElementById('sp-image').click()">
                <i data-lucide="upload-cloud"></i> اختيار صورة من الجهاز
              </button>
              <button type="button" class="btn-danger-soft" id="btn-remove-sp-image" style="display:none;" onclick="clearShortPostImageSelection(event)">
                <i data-lucide="trash-2"></i> إزالة
              </button>
            </div>

            <div style="margin-top:10px;">
              <input type="text" name="image_url" id="sp-image-url" form="form-shortpost-full" class="form-control" style="font-size:12px;" placeholder="أو الصق رابط صورة خارجي (Direct URL)...">
            </div>

            <div class="image-upload-hint">
              <span>تظهر الصورة بأبعادها الطبيعية كاملة. وإذا أدخلت رابطاً خارجياً فسيتم تحميل الصورة ورفعها على السيرفر تلقائياً وتخزين اسمها فقط في قاعدة البيانات.</span>
            </div>
          </div>
        </div>

        <!-- YouTube Shorts & Article Link Card -->
        <div class="card meta-card">
          <div class="card-header-clean">
            <div class="card-title-wrap">
              <i data-lucide="youtube" style="color:#ef4444;"></i>
              <h3>فيديو YouTube Shorts ورابط المقال (اختياري)</h3>
            </div>
          </div>
          <div style="margin-top:12px;">
            <div class="form-group">
              <label class="editor-label" style="font-size:12px;">رابط فيديو YouTube أو Shorts</label>
              <input type="url" name="youtube_url" id="sp-youtube-url" form="form-shortpost-full" class="form-control" style="font-size:12.5px; direction:ltr;" placeholder="https://youtube.com/shorts/XXXXXXX">
              <small style="font-size:11px; color:var(--text-muted); display:block; margin-top:4px;">إذا أضفت رابط يوتيوب سيظهر الفيديو مباشرة داخل شاشة الريلز (Reels).</small>
            </div>
            <div class="form-group" style="margin-bottom:0;">
              <label class="editor-label" style="font-size:12px;">رابط المقال الكامل المرتبط (زر «اقرأ المقال الكامل»)</label>
              <input type="url" name="target_url" id="sp-target-url" form="form-shortpost-full" class="form-control" style="font-size:12.5px; direction:ltr;" placeholder="https://9sty.com/...">
              <small style="font-size:11px; color:var(--text-muted); display:block; margin-top:4px;">اتركه فارغاً ليتم اختيار أحدث مقال مرتبط من نفس القسم تلقائياً.</small>
            </div>
          </div>
        </div>

        <!-- Google SEO Metas Card -->
        <div class="card meta-card">
          <div class="card-header-clean">
            <div class="card-title-wrap">
              <i data-lucide="search" style="color:var(--brand-600);"></i>
              <h3>بيانات Google SEO</h3>
            </div>
          </div>

          <div style="margin-top:12px;">
            <div class="form-group">
              <label class="editor-label" style="font-size:12px;">Meta Title (عنوان محرك البحث)</label>
              <input type="text" name="meta_title" id="sp-meta-title" form="form-shortpost-full" class="form-control" placeholder="عنوان SEO في نتائج Google..." oninput="updateGooglePreview()">
            </div>
            <div class="form-group">
              <label class="editor-label" style="font-size:12px;">Meta Description (وصف محرك البحث)</label>
              <textarea name="meta_description" id="sp-meta-desc" form="form-shortpost-full" class="form-control" rows="2" placeholder="وصف موجز يظهر في Google..." oninput="updateGooglePreview()"></textarea>
              <small style="font-size:11px; color:var(--text-muted);"><span id="sp-meta-desc-len">0</span> / 155 حرف</small>
            </div>
            <div class="form-group">
              <label class="editor-label" style="font-size:12px;">Keywords (كلمات مفتاحية)</label>
              <input type="text" name="meta_keywords" id="sp-meta-keywords" form="form-shortpost-full" class="form-control" placeholder="أخبار، عاجل، المغرب...">
            </div>

            <!-- Google Live SERP Preview -->
            <div style="margin-top:10px;">
              <span style="font-size:12px; font-weight:700; color:var(--text); display:block; margin-bottom:4px;">
                <i data-lucide="eye" style="width:14px; height:14px; vertical-align:middle;"></i> معاينة الظهور في Google:
              </span>
              <div class="google-preview-card">
                <div class="google-preview-cite">
                  <span id="google-preview-url">https://9sty.com › AjNz6hWej0</span>
                </div>
                <div class="google-preview-title" id="google-preview-title">عنوان المنشور في Google</div>
                <div class="google-preview-snippet" id="google-preview-desc">وصف المنشور كما سيظهر في نتائج بحث Google للمستخدمين...</div>
              </div>
            </div>
          </div>
        </div>

      </div>
    </form>`;

  // Populate categories
  populateShortPostCategories();

  // Initialize Rich editor & live image preview
  initShortRichEditor();
  initShortImagePreview();

  if (id) {
    fetch('api.php?action=get_short_post&id=' + id)
      .then(r => r.json())
      .then(d => {
        if (!d.success || !d.post) { showToast(d.message || 'تعذر تحميل المنشور', 'error'); return; }
        var p = d.post;
        document.getElementById('sp-title').value = p.title || '';
        document.getElementById('sp-slug').value = p.slug || '';
        document.getElementById('sp-slug-preview').textContent = p.slug || '';
        document.getElementById('sp-excerpt').value = p.excerpt || '';
        document.getElementById('sp-status').value = p.status || 'published';
        updateShortStatusBadge(p.status || 'published');
        populateShortPostCategories(p.category_id);

        var surface = document.getElementById('sp-editor-surface');
        var textarea = document.getElementById('sp-content');
        var rawContent = p.content || '';
        if (surface) surface.innerHTML = rawContent;
        if (textarea) textarea.value = rawContent;
        updateShortEditorStats();

        // Metas
        var metas = p.metas_parsed || {};
        document.getElementById('sp-meta-title').value = metas.meta_title || '';
        document.getElementById('sp-meta-desc').value = metas.meta_description || '';
        document.getElementById('sp-meta-keywords').value = metas.keywords || '';
        if (document.getElementById('sp-youtube-url')) {
          document.getElementById('sp-youtube-url').value = metas.youtube_url || '';
        }
        if (document.getElementById('sp-target-url')) {
          document.getElementById('sp-target-url').value = metas.target_url || '';
        }

        if (p.image) {
          var src = p.image.startsWith('http') ? p.image : 'https://cdn.9sty.com/uploads/' + p.image;
          renderShortImagePreview(src, p.image, 'الصورة الحالية', false);
        }
        updateGooglePreview();
        refreshIcons();
      });
  } else {
    // New short post: generate unique code like "AjNz6hWej0"
    generateNewShortPostSlug();
  }

  refreshIcons();
}

function setShortEditorMode(mode) {
  var surface = document.getElementById('sp-editor-surface');
  var textarea = document.getElementById('sp-content');
  var toolbar = document.getElementById('sp-editor-toolbar');
  var btnVisual = document.getElementById('btn-sp-mode-visual');
  var btnCode = document.getElementById('btn-sp-mode-code');

  if (!surface || !textarea) return;

  if (mode === 'code') {
    textarea.value = surface.innerHTML;
    surface.style.display = 'none';
    textarea.style.display = 'block';
    if (toolbar) toolbar.style.opacity = '0.5';
    if (toolbar) toolbar.style.pointerEvents = 'none';
    if (btnVisual) btnVisual.classList.remove('active');
    if (btnCode) btnCode.classList.add('active');
  } else {
    surface.innerHTML = textarea.value;
    textarea.style.display = 'none';
    surface.style.display = 'block';
    if (toolbar) toolbar.style.opacity = '1';
    if (toolbar) toolbar.style.pointerEvents = 'auto';
    if (btnCode) btnCode.classList.remove('active');
    if (btnVisual) btnVisual.classList.add('active');
    surface.focus();
  }
}

function initShortRichEditor() {
  var surface = document.getElementById('sp-editor-surface');
  var textarea = document.getElementById('sp-content');
  var toolbar = document.getElementById('sp-editor-toolbar');
  if (!surface || !textarea || !toolbar) return;

  toolbar.querySelectorAll('.tb-btn[data-command]').forEach(btn => {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      var cmd = btn.getAttribute('data-command');
      var val = btn.getAttribute('data-value') || null;

      surface.focus();
      if (cmd === 'formatBlock') {
        document.execCommand('formatBlock', false, '<' + val + '>');
      } else {
        document.execCommand(cmd, false, val);
      }

      textarea.value = surface.innerHTML;
      updateShortEditorStats();
      updateGooglePreview();
    });
  });

  surface.addEventListener('input', function () {
    textarea.value = surface.innerHTML;
    updateShortEditorStats();
    updateGooglePreview();
  });

  textarea.addEventListener('input', function () {
    surface.innerHTML = textarea.value;
    updateShortEditorStats();
    updateGooglePreview();
  });

  updateShortEditorStats();
}

function updateShortEditorStats() {
  var surface = document.getElementById('sp-editor-surface');
  if (!surface) return;
  var text = surface.innerText || surface.textContent || '';
  var cleanText = text.trim();
  var wordCount = cleanText ? cleanText.split(/\s+/).filter(Boolean).length : 0;
  var charCount = cleanText.length;
  var readingMinutes = Math.max(1, Math.ceil(wordCount / 180));

  var elWords = document.getElementById('stat-sp-words');
  var elChars = document.getElementById('stat-sp-chars');
  var elTime = document.getElementById('stat-sp-reading-time');

  if (elWords) elWords.innerHTML = `<i data-lucide="file-text"></i> <strong>${wordCount}</strong> كلمة`;
  if (elChars) elChars.innerHTML = `<strong>${charCount}</strong> حرف`;
  if (elTime) elTime.innerHTML = `<i data-lucide="clock"></i> قراءة في <strong>${readingMinutes}</strong> دقيقة`;
  refreshIcons();
}

function promptInsertShortLink() {
  var surface = document.getElementById('sp-editor-surface');
  if (!surface) return;
  var url = prompt('أدخل رابط الموقع (URL):', 'https://');
  if (!url || url.trim() === '' || url.trim() === 'https://') return;
  url = url.trim();

  surface.focus();
  document.execCommand('createLink', false, url);

  var textarea = document.getElementById('sp-content');
  if (textarea) textarea.value = surface.innerHTML;
  updateShortEditorStats();
  updateGooglePreview();
}

function updateShortStatusBadge(status) {
  var badge = document.getElementById('sp-status-badge');
  if (!badge) return;
  badge.className = 'badge ' + status;
  var map = { published: 'منشور للعموم', draft: 'مسودة خاصة', archived: 'مؤرشف' };
  badge.textContent = map[status] || status;
}

function initShortImagePreview() {
  var fileInput = document.getElementById('sp-image');
  var previewBox = document.getElementById('sp-image-preview');
  var urlInput = document.getElementById('sp-image-url');
  if (!fileInput || !previewBox) return;

  fileInput.addEventListener('change', function (e) {
    var file = e.target.files && e.target.files[0];
    if (!file) return;

    if (!file.type.match(/^image\//)) {
      showToast('يرجى اختيار ملف صورة صالح', 'error');
      fileInput.value = '';
      return;
    }

    var reader = new FileReader();
    reader.onload = function (evt) {
      var sizeKb = (file.size / 1024).toFixed(1) + ' KB';
      renderShortImagePreview(evt.target.result, file.name, sizeKb, true);
    };
    reader.readAsDataURL(file);
  });

  if (urlInput) {
    urlInput.addEventListener('input', function () {
      var val = urlInput.value.trim();
      if (val && (!fileInput.files || !fileInput.files.length)) {
        renderShortImagePreview(val, 'صورة خارجية', 'رابط مباشر', true);
      }
    });
  }

  previewBox.addEventListener('dragover', function (e) {
    e.preventDefault();
    previewBox.classList.add('drag-active');
  });

  previewBox.addEventListener('dragleave', function () {
    previewBox.classList.remove('drag-active');
  });

  previewBox.addEventListener('drop', function (e) {
    e.preventDefault();
    previewBox.classList.remove('drag-active');
    if (e.dataTransfer.files && e.dataTransfer.files[0]) {
      fileInput.files = e.dataTransfer.files;
      var event = new Event('change');
      fileInput.dispatchEvent(event);
    }
  });
}

function renderShortImagePreview(src, name, metaLabel, isNew) {
  var previewBox = document.getElementById('sp-image-preview');
  var btnRemove = document.getElementById('btn-remove-sp-image');
  if (!previewBox) return;

  var badgeText = isNew ? 'معاينة الصورة الجديدة' : 'الصورة الحالية';
  var badgeIcon = isNew ? 'sparkles' : 'check';

  previewBox.innerHTML = `
    <div class="preview-img-container" style="width:100%; height:auto; display:flex; justify-content:center; align-items:center; position:relative;">
      <img src="${src}" class="main-preview-img" alt="${escapeHTML(name || 'غلاف المنشور')}" style="width:100%; height:auto; max-height:none; object-fit:contain; display:block; border-radius:10px;">
      <div class="preview-badge-overlay">
        <i data-lucide="${badgeIcon}"></i>
        <span>${badgeText} (${escapeHTML(metaLabel || '')})</span>
      </div>
    </div>
  `;

  if (btnRemove) btnRemove.style.display = 'inline-flex';
  refreshIcons();
}

function clearShortPostImageSelection(e) {
  if (e) e.stopPropagation();
  var fileInput = document.getElementById('sp-image');
  if (fileInput) fileInput.value = '';
  var urlInput = document.getElementById('sp-image-url');
  if (urlInput) urlInput.value = '';

  var previewBox = document.getElementById('sp-image-preview');
  if (previewBox) {
    previewBox.innerHTML = `
      <div class="empty-image-placeholder" id="empty-sp-image-placeholder">
        <i data-lucide="image-plus"></i>
        <span>لا توجد صورة محددة بعد</span>
        <small>اسحب الصورة هنا أو اضغط للاختيار (تظهر بأبعادها الأصلية كاملة)</small>
      </div>
    `;
  }

  var btnRemove = document.getElementById('btn-remove-sp-image');
  if (btnRemove) btnRemove.style.display = 'none';
  refreshIcons();
}

function saveShortPostFull(e) {
  e.preventDefault();
  var form = document.getElementById('form-shortpost-full');
  if (!form) return;

  var surface = document.getElementById('sp-editor-surface');
  var textarea = document.getElementById('sp-content');
  if (surface && textarea) {
    if (surface.style.display !== 'none') {
      textarea.value = surface.innerHTML;
    } else {
      surface.innerHTML = textarea.value;
    }
  }

  var contentVal = textarea ? textarea.value.trim() : '';
  if (!contentVal || contentVal === '<p><br></p>' || contentVal === '<br>') {
    showToast('المرجو كتابة محتوى أو وصف للمنشور (حقل إجباري)', 'error');
    return;
  }

  var btn = form.querySelector('button[type="submit"]');
  var original = btn ? btn.innerHTML : 'حفظ';
  if (btn) { btn.disabled = true; btn.innerHTML = 'جارٍ الحفظ...'; }

  var fd = new FormData(form);

  fetch('api.php?action=save_short_post', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      if (d.success) {
        showToast(d.message || 'تم حفظ المنشور القصير بنجاح');
        cancelShortPostEdit();
      } else {
        showToast(d.message || 'حدث خطأ أثناء الحفظ', 'error');
        if (btn) { btn.disabled = false; btn.innerHTML = original; refreshIcons(); }
      }
    })
    .catch(() => {
      showToast('خطأ في الاتصال بالسيرفر', 'error');
      if (btn) { btn.disabled = false; btn.innerHTML = original; refreshIcons(); }
    });
}

function cancelShortPostEdit() {
  var url = new URL(window.location.href);
  url.searchParams.delete('edit_short_post');
  url.searchParams.delete('new_short_post');
  window.history.pushState({}, '', url);
  loadSection('shortposts');
}

function generateNewShortPostSlug() {
  fetch('api.php?action=generate_short_post_code')
    .then(r => r.json())
    .then(d => {
      if (d.success && d.slug) {
        var slugInput = document.getElementById('sp-slug');
        if (slugInput) slugInput.value = d.slug;
        var preview = document.getElementById('sp-slug-preview');
        if (preview) preview.textContent = d.slug;
        var gSlug = document.getElementById('google-preview-slug');
        if (gSlug) gSlug.textContent = d.slug;
        updateGooglePreview();
      }
    })
    .catch(() => {
      // Local fallback generator (10 alphanumeric chars)
      var chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
      var res = '';
      for (var i = 0; i < 10; i++) res += chars.charAt(Math.floor(Math.random() * chars.length));
      var slugInput = document.getElementById('sp-slug');
      if (slugInput) slugInput.value = res;
      var preview = document.getElementById('sp-slug-preview');
      if (preview) preview.textContent = res;
      var gSlug = document.getElementById('google-preview-slug');
      if (gSlug) gSlug.textContent = res;
      updateGooglePreview();
    });
}

function handleShortPostTitleChange() {
  updateGooglePreview();
}

function updateGooglePreview() {
  var slug = (document.getElementById('sp-slug') ? document.getElementById('sp-slug').value.trim() : '') || 'AjNz6hWej0';
  var slugEl = document.getElementById('sp-slug-preview');
  if (slugEl) slugEl.textContent = slug;

  var customMetaTitle = document.getElementById('sp-meta-title') ? document.getElementById('sp-meta-title').value.trim() : '';
  var customMetaDesc = document.getElementById('sp-meta-desc') ? document.getElementById('sp-meta-desc').value.trim() : '';
  var postTitle = document.getElementById('sp-title') ? document.getElementById('sp-title').value.trim() : '';
  
  var postDesc = '';
  var surface = document.getElementById('sp-editor-surface');
  var textarea = document.getElementById('sp-content');
  if (surface && surface.innerText) {
    postDesc = surface.innerText.trim();
  } else if (textarea && textarea.value) {
    postDesc = textarea.value.replace(/<[^>]*>/g, '').trim();
  }

  // SERP Title
  var displayTitle = customMetaTitle;
  if (!displayTitle) {
    displayTitle = postTitle || (postDesc.substring(0, 60) || 'عنوان المنشور');
    displayTitle += ' | أخبار المغرب';
  }

  // SERP Desc
  var displayDesc = customMetaDesc || (postDesc.substring(0, 155) || 'وصف المنشور كما سيظهر في نتائج بحث Google للمستخدمين...');

  var gSlug = document.getElementById('google-preview-slug');
  var gTitle = document.getElementById('google-preview-title');
  var gDesc = document.getElementById('google-preview-desc');
  var gLen = document.getElementById('sp-meta-desc-len');

  if (gSlug) gSlug.textContent = slug;
  if (gTitle) gTitle.textContent = displayTitle;
  if (gDesc) gDesc.textContent = displayDesc;
  if (gLen) gLen.textContent = (customMetaDesc || displayDesc).length;
}

function toggleSeoAccordion() {
  var body = document.getElementById('sp-seo-body');
  var chevron = document.getElementById('sp-seo-chevron');
  if (!body) return;
  if (body.style.display === 'none') {
    body.style.display = 'block';
    if (chevron) chevron.style.transform = 'rotate(0deg)';
  } else {
    body.style.display = 'none';
    if (chevron) chevron.style.transform = 'rotate(180deg)';
  }
}

function previewShortPostImage(input) {
  if (input.files && input.files[0]) {
    var reader = new FileReader();
    reader.onload = function(e) {
      var box = document.getElementById('sp-image-preview');
      if (box) box.innerHTML = `<img src="${e.target.result}" style="max-height:160px; max-width:100%; border-radius:8px; object-fit:contain;">`;
    };
    reader.readAsDataURL(input.files[0]);
  }
}

function previewShortPostImageUrl(url) {
  var trimmed = (url || '').trim();
  var box = document.getElementById('sp-image-preview');
  if (box && trimmed) {
    box.innerHTML = `<img src="${trimmed}" onerror="this.onerror=null; this.src='https://cdn.9sty.com/uploads/no-images-news.webp';" style="max-height:160px; max-width:100%; border-radius:8px; object-fit:contain;">`;
  }
}

function saveShortPost(e) {
  e.preventDefault();
  var form = document.getElementById('form-shortpost');
  if (!form) return;

  var desc = document.getElementById('sp-description').value.trim();
  if (!desc) {
    showToast('المرجو كتابة وصف المنشور (حقل إجباري)', 'error');
    return;
  }

  var btn = document.getElementById('btn-save-shortpost');
  var origText = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = 'جارٍ الحفظ...';

  var fd = new FormData(form);

  fetch('api.php?action=save_short_post', {
    method: 'POST',
    body: fd
  })
    .then(r => r.json())
    .then(d => {
      btn.disabled = false;
      btn.innerHTML = origText;
      refreshIcons();

      if (d.success) {
        showToast(d.message || 'تم حفظ المنشور بنجاح');
        closeModal('shortpost');
        renderShortPosts(document.getElementById('main-content'), shortPostsState.page);
      } else {
        showToast(d.message || 'حدث خطأ أثناء الحفظ', 'error');
      }
    })
    .catch(() => {
      btn.disabled = false;
      btn.innerHTML = origText;
      refreshIcons();
      showToast('تعذر الاتصال بالسيرفر', 'error');
    });
}

function deleteShortPost(id) {
  if (!confirm('هل أنت متأكد من حذف هذا المنشور القصير؟')) return;

  var fd = new FormData();
  fd.append('id', id);

  fetch('api.php?action=delete_short_post', {
    method: 'POST',
    body: fd
  })
    .then(r => r.json())
    .then(d => {
      if (d.success) {
        showToast(d.message || 'تم حذف المنشور');
        renderShortPosts(document.getElementById('main-content'), shortPostsState.page);
      } else {
        showToast(d.message || 'حدث خطأ أثناء الحذف', 'error');
      }
    })
    .catch(() => {
      showToast('تعذر الاتصال بالسيرفر', 'error');
    });
}

function copyShortPostLink(slug) {
  var fullUrl = 'https://9sty.com/' + encodeURIComponent(slug);
  navigator.clipboard.writeText(fullUrl)
    .then(() => showToast('تم نسخ رابط المنشور: ' + fullUrl))
    .catch(() => showToast('تعذر النسخ إلى الحافظة', 'error'));
}

// ---------- Categories ----------
function renderCategories(container) {
  fetch('api.php?action=list_categories')
    .then(r => r.json())
    .then(data => {
      if (!data.success) return;
      var rows = '';
      data.categories.forEach(c => {
        var headerBadge = c.show_in_header != 0
          ? '<span class="badge active">ظاهر</span>'
          : '<span class="badge inactive">مخفي</span>';
        rows += `
              <tr>
                <td style="color:var(--text-muted); font-weight:600;">#${c.id}</td>
                <td style="font-weight:600;">${escapeHTML(c.name)}</td>
                <td><code style="color:var(--text-muted); font-size:12px;">/${escapeHTML(c.slug)}</code></td>
                <td>${headerBadge}</td>
                <td><span class="badge ${c.status}">${c.status === 'active' ? 'نشط' : 'معطل'}</span></td>
                <td>
                  <div class="table-actions">
                    <button class="act-btn" onclick="editCategoryModal(${c.id}, '${escapeJS(c.name)}', '${escapeJS(c.status)}', ${c.show_in_header != 0 ? 1 : 0}, '${escapeJS(c.meta_title)}', '${escapeJS(c.meta_description)}')" title="تعديل"><i data-lucide="pencil"></i></button>
                    <button class="act-btn del" onclick="deleteCategory(${c.id})" title="حذف"><i data-lucide="trash-2"></i></button>
                  </div>
                </td>
              </tr>`;
      });

      container.innerHTML = `
            <div class="card">
              <div class="card-header">
                <h2>الأقسام والتصنيفات</h2>
                <button class="btn" onclick="showAddCategoryModal()"><i data-lucide="plus"></i> قسم جديد</button>
              </div>
              <div class="table-responsive">
                <table>
                  <thead><tr><th>ID</th><th>الاسم</th><th>Slug</th><th>الهيدر</th><th>الحالة</th><th>إجراءات</th></tr></thead>
                  <tbody>${rows || `<tr><td colspan="6"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد أقسام</p></div></td></tr>`}</tbody>
                </table>
              </div>
            </div>`;
      refreshIcons();
    });
}

// ---------- AdSense ----------
function renderAdsense(container) {
  fetch('api.php?action=list_adsense')
    .then(r => r.json())
    .then(data => {
      if (!data.success) return;
      var rows = '';
      data.adsense.forEach(ad => {
        var isCustomCode = ad.code ? '<span class="badge sponsored">كود مخصص</span>' : '<span style="color:var(--text-faint);">—</span>';
        rows += `
              <tr>
                <td style="font-weight:600;">${escapeHTML(ad.slot_name)}</td>
                <td><code style="font-size:12px; color:var(--text-muted);">${escapeHTML(ad.ad_client || '—')}</code></td>
                <td><code style="font-size:12px; color:var(--text-muted);">${escapeHTML(ad.ad_slot || '—')}</code></td>
                <td><code style="font-size:12px;">${escapeHTML(ad.ad_format || '—')}</code></td>
                <td>${isCustomCode}</td>
                <td><span class="badge ${ad.is_active ? 'active' : 'inactive'}">${ad.is_active ? 'نشط' : 'معطل'}</span></td>
                <td>
                  <div class="table-actions">
                    <button class="act-btn" onclick="editAdsenseModal(${ad.id}, '${escapeJS(ad.slot_name)}', '${escapeJS(ad.ad_client || '')}', '${escapeJS(ad.ad_slot || '')}', '${escapeJS(ad.ad_format || '')}', ${ad.is_active}, '${escapeJS(ad.code || '')}')" title="تعديل"><i data-lucide="pencil"></i></button>
                    <button class="act-btn del" onclick="deleteAdsense(${ad.id})" title="حذف"><i data-lucide="trash-2"></i></button>
                  </div>
                </td>
              </tr>`;
      });

      container.innerHTML = `
            <div class="card">
              <div class="card-header">
                <h2>مساحات AdSense</h2>
                <button class="btn" onclick="showAddAdsenseModal()"><i data-lucide="plus"></i> مساحة جديدة</button>
              </div>
              <div class="table-responsive">
                <table>
                  <thead><tr><th>Slot</th><th>Client</th><th>Ad Slot</th><th>Format</th><th>كود مخصص</th><th>الحالة</th><th>إجراءات</th></tr></thead>
                  <tbody>${rows || `<tr><td colspan="7"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد مساحات</p></div></td></tr>`}</tbody>
                </table>
              </div>
            </div>`;
      refreshIcons();
    });
}

// ---------- Banners ----------
function syncJanabioBanners(btn) {
  var orig = btn ? btn.innerHTML : '';
  if (btn) {
    btn.disabled = true;
    btn.innerHTML = 'جارٍ الجلب...';
  }
  fetch('api.php?action=sync_janabio_products', { method: 'POST' })
    .then(r => r.json())
    .then(d => {
      if (btn) { btn.disabled = false; btn.innerHTML = orig; refreshIcons(); }
      showToast(d.message || (d.success ? 'تم التحديث' : 'فشل التحديث'), d.success ? 'success' : 'error');
      if (d.success) renderBanners(document.getElementById('main-content'));
    })
    .catch(() => {
      if (btn) { btn.disabled = false; btn.innerHTML = orig; refreshIcons(); }
      showToast('خطأ في الاتصال بالخادم', 'error');
    });
}

function fillJanabioAffiliateBannerUrl() {
  var inp = document.getElementById('banner-url');
  var code = window.__janabioAffiliateCode || 'JBDFAE3B';
  if (inp) {
    inp.value = code ? ('https://ma.janabio.com/?ref=' + encodeURIComponent(code)) : 'https://ma.janabio.com/';
    inp.focus();
  }
}

function renderBanners(container) {
  container.innerHTML = `<div class="card"><div class="loader-shimmer" style="height:80px;"></div></div>`;

  fetch('api.php?action=list_banners')
    .then(r => r.json())
    .then(data => {
      if (!data.success) { container.innerHTML = `<div class="error-msg">${escapeHTML(data.message)}</div>`; return; }
      var stats = data.stats || { total_clicks: 0, total_unique_ips: 0, top_banner: '—' };
      var affCode = data.affiliate_code !== undefined ? data.affiliate_code : 'JBDFAE3B';
      window.__janabioAffiliateCode = affCode;
      var affUrl = affCode ? `https://ma.janabio.com/?ref=${encodeURIComponent(affCode)}` : 'https://ma.janabio.com/';
      var rows = '';

      (data.banners || []).forEach(b => {
        var img = b.image ? (b.image.startsWith('http') ? b.image : `https://cdn.9sty.com/uploads/${b.image}`) : '';
        var imgTag = img ? `<img class="thumb-preview" src="${img}" style="width:60px;height:44px;object-fit:cover;">` : '<span style="color:var(--text-faint);font-size:11px;">—</span>';
        var price = b.price ? `<strong style="color:var(--brand-600);">${b.price} MAD</strong>${b.promo_price ? `<div style="text-decoration:line-through;color:var(--text-faint);font-size:10.5px;">${b.promo_price}</div>` : ''}` : '<span style="color:var(--text-faint);font-size:11px;">—</span>';

        var clicksBadge = `<span style="display:inline-flex;align-items:center;gap:4px;font-weight:800;color:#2563eb;font-size:15px;"><i data-lucide="mouse-pointer-click" style="width:14px;height:14px;"></i> ${(b.total_clicks || 0).toLocaleString('en')}</span>`;
        var c7 = `<span style="color:#059669;font-weight:700;">${(b.clicks_7d || 0).toLocaleString('en')}</span>`;
        var c30 = `<span style="color:#d97706;font-weight:700;">${(b.clicks_30d || 0).toLocaleString('en')}</span>`;
        var ips = `<span style="color:var(--text-muted);font-weight:600;">${(b.unique_ips || 0).toLocaleString('en')}</span>`;
        var lastClick = b.last_click
          ? `<span style="font-size:11px;color:var(--text-faint);">${escapeHTML((b.last_click || '').substring(0, 16))}</span>`
          : `<span style="font-size:11px;color:var(--text-faint);">—</span>`;

        var slugBadge = b.slug ? `<code style="font-size:10.5px;background:var(--surface-2);padding:2px 6px;border-radius:4px;color:var(--text-muted);direction:ltr;display:inline-block;">${escapeHTML(b.slug)}</code>` : '';
        var typeBadge = b.is_janabio
          ? `<span class="badge" style="background:#dbeafe;color:#1d4ed8;font-size:10px;margin-right:4px;">JanaBio</span>`
          : `<span class="badge" style="background:#ede9fe;color:#6d28d9;font-size:10px;margin-right:4px;">مخصص</span>`;
        var actionButtons = b.is_janabio
          ? `<button class="act-btn" onclick="openBannerClicks('${escapeJS(b.slug)}', '${escapeJS(b.name)}')" title="تفاصيل النقرات"><i data-lucide="bar-chart-3"></i></button>`
          : `<button class="act-btn" onclick="openBannerClicks('${escapeJS(b.slug)}', '${escapeJS(b.name)}')" title="تفاصيل النقرات"><i data-lucide="bar-chart-3"></i></button>
             <button class="act-btn" onclick="editBannerModal(${b.id}, '${escapeJS(b.name)}', '${escapeJS(b.url)}', '${escapeJS(b.price || '')}', '${escapeJS(b.promo_price || '')}', ${b.is_active}, '${escapeJS(b.image)}')" title="تعديل"><i data-lucide="pencil"></i></button>
             <button class="act-btn del" onclick="deleteBanner(${b.id})" title="حذف"><i data-lucide="trash-2"></i></button>`;

        rows += `
          <tr>
            <td style="color:var(--text-muted);font-weight:600;">#${escapeHTML(String(b.id))}</td>
            <td>${imgTag}</td>
            <td>
              <div style="font-weight:700;">${escapeHTML(b.name)}</div>
              <div style="margin-top:3px;">${typeBadge} ${slugBadge}</div>
            </td>
            <td>${price}</td>
            <td style="text-align:center;">${clicksBadge}<div style="font-size:10px;color:var(--text-faint);margin-top:2px;">إجمالي</div></td>
            <td style="text-align:center;">${c7}<div style="font-size:10px;color:var(--text-faint);">7 أيام</div></td>
            <td style="text-align:center;">${c30}<div style="font-size:10px;color:var(--text-faint);">30 يوم</div></td>
            <td style="text-align:center;">${ips}<div style="font-size:10px;color:var(--text-faint);">IPs</div></td>
            <td>${lastClick}</td>
            <td><span class="badge ${b.is_active ? 'active' : 'inactive'}">${b.is_active ? 'نشط' : 'معطل'}</span></td>
            <td>
              <div class="table-actions">
                ${actionButtons}
              </div>
            </td>
          </tr>`;
      });

      var plStats = data.placement_stats || [];
      var plHtml = '';
      if (plStats.length) {
        plHtml = plStats.map(p => `
          <div style="padding:10px 12px; background:var(--surface-2); border:1px solid var(--border); border-radius:10px;">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:6px;">
              <div style="font-weight:700; font-size:13px; color:var(--text);">
                ${escapeHTML(p.label)}
                <code style="font-size:10px; color:var(--text-faint); background:var(--surface); padding:1px 6px; border-radius:4px; margin-right:6px; direction:ltr;">${escapeHTML(p.placement)}</code>
              </div>
              <div style="font-size:12.5px; font-weight:800; color:var(--info);">
                ${Number(p.clicks).toLocaleString('en')} نقرة
                <span style="color:var(--text-faint); font-weight:600;">(${p.pct}% • ${Number(p.unique_ips).toLocaleString('en')} IP)</span>
              </div>
            </div>
            <div style="height:8px; background:var(--border); border-radius:999px; overflow:hidden;">
              <div style="height:100%; width:${Math.max(2, Math.min(100, p.pct))}%; background:linear-gradient(90deg, #f1d025, #1c3452); border-radius:999px;"></div>
            </div>
          </div>`).join('');
      } else {
        plHtml = `<div style="color:var(--text-muted); font-size:12.5px; padding:10px; text-align:center;">لا توجد بيانات أماكن نقرات بعد — ستظهر هنا تلقائياً عند كل نقرة جديدة.</div>`;
      }

      container.innerHTML = `
        <div class="stats-grid" style="margin-bottom:20px;">
          <div class="stat-card">
            <div class="stat-icon" style="background:#dbeafe;color:#2563eb;"><i data-lucide="mouse-pointer-click"></i></div>
            <div class="stat-info"><span class="stat-label">إجمالي النقرات</span><span class="stat-value">${(stats.total_clicks || 0).toLocaleString('en')}</span></div>
          </div>
          <div class="stat-card">
            <div class="stat-icon" style="background:#ecfdf5;color:#059669;"><i data-lucide="users"></i></div>
            <div class="stat-info"><span class="stat-label">عناوين IP فريدة</span><span class="stat-value">${(stats.total_unique_ips || 0).toLocaleString('en')}</span></div>
          </div>
          <div class="stat-card">
            <div class="stat-icon" style="background:#fef3c7;color:#d97706;"><i data-lucide="star"></i></div>
            <div class="stat-info"><span class="stat-label">البنر الأكثر نقراً</span><span class="stat-value" style="font-size:16px;">${escapeHTML((stats.top_banner || '—').substring(0, 20))}</span></div>
          </div>
          <div class="stat-card">
            <div class="stat-icon" style="background:#ede9fe;color:#6d28d9;"><i data-lucide="map-pin"></i></div>
            <div class="stat-info"><span class="stat-label">أفضل مكان للنقرات</span><span class="stat-value" style="font-size:14px;">${escapeHTML((stats.top_placement || '—'))}</span></div>
          </div>
        </div>

        <div class="card" style="margin-bottom:20px;">
          <div class="card-header">
            <h2 style="display:flex;align-items:center;gap:8px;"><i data-lucide="map-pin"></i> تحليل أماكن النقرات (من أين تأتي النقرات بالضبط)</h2>
          </div>
          <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(280px, 1fr)); gap:10px;">
            ${plHtml}
          </div>
        </div>

        <div class="card">
          <div class="card-header" style="flex-wrap:wrap;gap:10px;">
            <div>
              <h2>البنرات المخصصة <span style="color:var(--text-muted);font-size:13px;">(${(data.banners || []).length})</span></h2>
              <div style="font-size:12px; color:var(--text-muted); margin-top:4px; display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <span><i class="fa-solid fa-link" style="font-size:14px;vertical-align:middle;"></i> رابط أفلييت JanaBio المفعّل:</span>
                <code style="background:var(--brand-50); color:var(--brand-600); padding:2px 8px; border-radius:6px; font-weight:700; direction:ltr;">${escapeHTML(affUrl)}</code>
                <a href="javascript:void(0)" onclick="settingsActiveTab='apis'; loadSection('settings');" style="font-size:11.5px; color:var(--info); text-decoration:underline;">تغيير الكود</a>
              </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <button type="button" class="btn btn-secondary" onclick="syncJanabioBanners(this)"><i data-lucide="refresh-cw"></i> جلب منتجات JanaBio</button>
              <button class="btn" onclick="showAddBannerModal()"><i data-lucide="plus"></i> بنر جديد</button>
            </div>
          </div>
          <div class="table-responsive">
            <table>
              <thead><tr>
                <th>ID</th><th>معاينة</th><th>الاسم</th><th>السعر</th>
                <th>إجمالي</th><th>7 أيام</th><th>30 يوم</th><th>IPs</th><th>آخر نقرة</th><th>الحالة</th><th>إجراءات</th>
              </tr></thead>
              <tbody>${rows || `<tr><td colspan="11"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد بنرات</p></div></td></tr>`}</tbody>
            </table>
          </div>
        </div>`;

      refreshIcons();
    })
    .catch(() => { container.innerHTML = `<div class="error-msg">تعذّر الاتصال</div>`; });
}
// ---------- Users ----------
function renderUsers(container) {
  fetch('api.php?action=list_users')
    .then(r => r.json())
    .then(data => {
      if (!data.success) return;
      var rows = '';
      data.users.forEach(u => {
        rows += `
              <tr>
                <td style="color:var(--text-muted); font-weight:600;">#${u.id}</td>
                <td style="font-weight:600;">${escapeHTML(u.username)}</td>
                <td style="color:var(--text-muted);">${escapeHTML(u.email)}</td>
                <td><span class="badge ${u.role == 1 ? 'active' : 'draft'}">${u.role == 1 ? 'مدير' : 'محرر'}</span></td>
                <td style="color:var(--text-muted); font-size:12px;">${escapeHTML(u.created_at || '')}</td>
                <td>
                  <div class="table-actions">
                    <button class="act-btn" onclick="editUserModal(${u.id}, '${escapeJS(u.username)}', '${escapeJS(u.email)}', ${u.role})" title="تعديل"><i data-lucide="pencil"></i></button>
                    <button class="act-btn del" onclick="deleteUser(${u.id})" title="حذف"><i data-lucide="trash-2"></i></button>
                  </div>
                </td>
              </tr>`;
      });

      container.innerHTML = `
            <div class="card">
              <div class="card-header">
                <h2>المستخدمون</h2>
                <button class="btn" onclick="showAddUserModal()"><i data-lucide="user-plus"></i> مستخدم جديد</button>
              </div>
              <div class="table-responsive">
                <table>
                  <thead><tr><th>ID</th><th>المستخدم</th><th>البريد</th><th>الصلاحية</th><th>الإنشاء</th><th>إجراءات</th></tr></thead>
                  <tbody>${rows || `<tr><td colspan="6"><div class="empty-state"><i data-lucide="inbox"></i><p>لا يوجد مستخدمون</p></div></td></tr>`}</tbody>
                </table>
              </div>
            </div>`;
      refreshIcons();
    });
}

// ---------- Comments ----------
function renderComments(container, page = 1) {
  container.innerHTML = `<div class="card"><div class="loader-shimmer" style="width:40%; margin-bottom:16px;"></div><div class="loader-shimmer"></div></div>`;

  fetch(`api.php?action=list_comments&page=${page}&per_page=20`)
    .then(r => r.json())
    .then(data => {
      if (!data.success) { container.innerHTML = `<div class="error-msg">${escapeHTML(data.message)}</div>`; return; }
      let rows = '';

      data.comments.forEach(c => {
        const hidden = c.status === 'hidden';
        const statusBadge = hidden ? '<span class="badge inactive">مخفي</span>' : '<span class="badge active">ظاهر</span>';
        const toggleIcon = hidden ? 'eye' : 'eye-off';
        const toggleTitle = hidden ? 'إظهار' : 'إخفاء';
        const postTitle = c.post_title
          ? `<span style="font-weight:600;">${escapeHTML(c.post_title)}</span>`
          : `<span style="color:var(--text-faint); font-size:12px;">(مقال محذوف)</span>`;
        const full = escapeHTML(c.comment || '');
        const snippet = full.length > 80 ? full.substring(0, 80) + '…' : full;

        rows += `
          <tr>
            <td style="color:var(--text-muted); font-weight:600;">#${c.id}</td>
            <td>
              <div style="font-weight:600;">${escapeHTML(c.name)}</div>
              <div style="font-size:11px; color:var(--text-faint); direction:ltr; text-align:right;">${escapeHTML(c.email || '')}</div>
            </td>
            <td style="max-width:200px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${postTitle}</td>
            <td style="max-width:260px; font-size:13px;" title="${full}">${snippet}</td>
            <td>${statusBadge}</td>
            <td style="color:var(--text-muted); font-size:12px;">${escapeHTML(c.created_at || '')}</td>
            <td>
              <div class="table-actions">
                <button class="act-btn" onclick="editCommentModal(${c.id})" title="تعديل"><i data-lucide="pencil"></i></button>
                <button class="act-btn warn" onclick="toggleHideComment(${c.id})" title="${toggleTitle}"><i data-lucide="${toggleIcon}"></i></button>
                <button class="act-btn del" onclick="deleteComment(${c.id})" title="حذف"><i data-lucide="trash-2"></i></button>
              </div>
            </td>
          </tr>`;
      });

      container.innerHTML = `
        <div class="card">
          <div class="card-header">
            <h2>تعليقات القراء <span style="color:var(--text-muted); font-size:13px; font-weight:600;">(${data.pagination.total})</span></h2>
          </div>
          <div class="table-responsive">
            <table>
              <thead><tr><th>ID</th><th>الكاتب</th><th>المقال</th><th>التعليق</th><th>الحالة</th><th>التاريخ</th><th>إجراءات</th></tr></thead>
              <tbody>${rows || `<tr><td colspan="7"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد تعليقات</p></div></td></tr>`}</tbody>
            </table>
          </div>
          ${renderPagination(data.pagination)}
        </div>`;

      refreshIcons();
      bindPagination(container, p => renderComments(container, p));
    })
    .catch(() => { container.innerHTML = `<div class="error-msg">تعذّر جلب التعليقات</div>`; });
}
// ---------- ShortLinks ----------
function renderShortLinks(container, page = 1) {
  container.innerHTML = `<div class="card"><div class="loader-shimmer" style="width:40%; margin-bottom:16px;"></div><div class="loader-shimmer"></div></div>`;

  fetch(`api.php?action=list_short_links&page=${page}&per_page=20`)
    .then(r => r.json())
    .then(data => {
      if (!data.success) { container.innerHTML = `<div class="error-msg">${escapeHTML(data.message)}</div>`; return; }
      let rows = '';

      data.short_links.forEach(l => {
        const shortUrl = `https://9sty.com/s/${l.short_code}`;
        rows += `
          <tr>
            <td style="color:var(--text-muted); font-weight:600;">#${l.id}</td>
            <td><code style="background:var(--brand-50); color:var(--brand-600); padding:4px 10px; border-radius:6px; font-weight:700; font-size:12px;">${escapeHTML(l.short_code)}</code></td>
            <td style="max-width:220px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
              <a href="${escapeHTML(l.destination_url)}" target="_blank" style="color:var(--info); font-weight:600; font-size:12.5px;">${escapeHTML(l.destination_url)}</a>
            </td>
            <td>
              <div style="display:flex; align-items:center; gap:6px;">
                <input type="text" readonly value="${shortUrl}" id="sl-url-${l.id}" style="font-size:11.5px; padding:5px 8px; border:1px solid var(--border); border-radius:6px; width:200px; background:var(--surface-2); color:var(--text-muted);">
                <button class="act-btn" onclick="copyShortLinkText('sl-url-${l.id}')" title="نسخ"><i data-lucide="copy"></i></button>
              </div>
            </td>
            <td style="font-weight:700; color:var(--brand-600);">${l.clicks}</td>
            <td style="color:var(--text-muted); font-size:12px;">${escapeHTML(l.created_at || '')}</td>
            <td>
              <div class="table-actions">
                <button class="act-btn" onclick="editShortLinkModal(${l.id}, '${escapeJS(l.short_code)}', '${escapeJS(l.destination_url)}')" title="تعديل"><i data-lucide="pencil"></i></button>
                <button class="act-btn del" onclick="deleteShortLink(${l.id})" title="حذف"><i data-lucide="trash-2"></i></button>
              </div>
            </td>
          </tr>`;
      });

      container.innerHTML = `
        <div class="card">
          <div class="card-header">
            <h2>الروابط المختصرة <span style="color:var(--text-muted); font-size:13px; font-weight:600;">(${data.pagination.total})</span></h2>
            <button class="btn" onclick="showAddShortLinkModal()"><i data-lucide="plus"></i> رابط جديد</button>
          </div>
          <div class="table-responsive">
            <table>
              <thead><tr><th>ID</th><th>الكود</th><th>الرابط</th><th>الرابط المختصر</th><th>النقرات</th><th>الإنشاء</th><th>إجراءات</th></tr></thead>
              <tbody>${rows || `<tr><td colspan="7"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد روابط</p></div></td></tr>`}</tbody>
            </table>
          </div>
          ${renderPagination(data.pagination)}
        </div>`;

      refreshIcons();
      bindPagination(container, p => renderShortLinks(container, p));
    })
    .catch(() => { container.innerHTML = `<div class="error-msg">تعذّر الجلب</div>`; });
}
// ---------- Settings ----------
var settingsActiveTab = 'site'; // 'site' | 'seo' | 'tracking' | 'apis' | 'appearance'

function getCsrfToken() {
  var m = document.querySelector('meta[name="csrf-token"]');
  return m ? (m.getAttribute('content') || '') : '';
}

function switchSettingsTab(tab) {
  settingsActiveTab = tab;
  document.querySelectorAll('.settings-tab-btn').forEach(btn => {
    btn.classList.toggle('active', btn.dataset.tab === tab);
  });
  document.querySelectorAll('.settings-tab-panel').forEach(panel => {
    panel.style.display = panel.dataset.tab === tab ? 'block' : 'none';
  });
  var saveBar = document.getElementById('settings-main-save-bar');
  if (saveBar) saveBar.style.display = (tab === 'meta') ? 'none' : 'flex';
  if (tab === 'meta') loadMetaAccountsPanel();
}

function previewSettingsImage(input, previewId, fileNameId, urlInputName) {
  const file = input.files && input.files[0];
  const nameEl = document.getElementById(fileNameId);
  const prevEl = document.getElementById(previewId);
  if (!file) {
    if (nameEl) nameEl.textContent = 'لم يتم اختيار ملف جديد';
    return;
  }
  if (nameEl) nameEl.textContent = file.name + ' (' + Math.round(file.size / 1024) + ' KB)';
  const reader = new FileReader();
  reader.onload = function (ev) {
    if (prevEl) {
      prevEl.innerHTML = `<img src="${ev.target.result}" alt="Preview">`;
    }
  };
  reader.readAsDataURL(file);
  if (urlInputName) {
    const urlInp = document.querySelector(`#form-settings input[name="${urlInputName}"]`);
    if (urlInp) urlInp.dataset.pendingFile = '1';
  }
}

function syncJanabioFromSettings(btn) {
  const orig = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = 'جارٍ المزامنة...';
  fetch('api.php?action=sync_janabio_products', { method: 'POST' })
    .then(r => r.json())
    .then(d => {
      btn.disabled = false;
      btn.innerHTML = orig;
      refreshIcons();
      showToast(d.message || (d.success ? 'تمت المزامنة' : 'فشلت المزامنة'), d.success ? 'success' : 'error');
    })
    .catch(() => {
      btn.disabled = false;
      btn.innerHTML = orig;
      refreshIcons();
      showToast('تعذّر الاتصال بـ JanaBio API', 'error');
    });
}

function renderSettings(container) {
  container.innerHTML = '<div class="card"><div class="loader-shimmer" style="height:120px;"></div></div>';

  Promise.all([
    fetch('api.php?action=get_settings', { cache: 'no-store' }).then(r => r.json()),
    fetch('api.php?action=get_color_settings', { cache: 'no-store' }).then(r => r.json())
  ]).then(([data, colorsData]) => {
    if (!data.success) { container.innerHTML = `<div class="error-msg">${escapeHTML(data.message)}</div>`; return; }
    const s = data.settings;
    const colors = (colorsData && colorsData.success && colorsData.colors) ? colorsData.colors : {};
    const activeTab = settingsActiveTab || 'site';

    const logoSrc = s.site_logo || 'https://cdn.9sty.com/uploads/logo_akhbaralmghrib.svg';
    const seoImgSrc = s.default_seo_image || 'https://cdn.9sty.com/uploads/no-images-news.webp';

    const tabs = [
      { id: 'site', icon: 'globe', label: 'إعدادات الموقع واللوجو' },
      { id: 'seo', icon: 'search', label: 'إعدادات SEO والمشاركة' },
      { id: 'apis', icon: 'plug', label: 'إعدادات الـ APIs' },
      { id: 'meta', icon: 'share-2', label: 'حسابات Meta' },
      { id: 'tracking', icon: 'bar-chart-3', label: 'أكواد التتبع والإعلانات' },
      { id: 'appearance', icon: 'palette', label: 'الألوان والمظهر' }
    ];

    container.innerHTML = `
      <div class="card">
        <div class="card-header" style="flex-wrap:wrap; gap:10px;">
          <h2>إعدادات الموقع والـ APIs و SEO</h2>
        </div>

        <div class="analytics-tabs" style="margin-bottom:20px;">
          ${tabs.map(t => `
            <button type="button" class="analytics-tab-btn settings-tab-btn ${activeTab === t.id ? 'active' : ''}" data-tab="${t.id}" onclick="switchSettingsTab('${t.id}')">
              <i data-lucide="${t.icon}"></i> ${t.label}
            </button>`).join('')}
        </div>

        <form id="form-settings" onsubmit="saveSettings(event)" enctype="multipart/form-data">

          <!-- ========== TAB 1: SITE IDENTITY, LOGO & SOCIAL ========== -->
          <div class="settings-tab-panel" data-tab="site" style="display:${activeTab === 'site' ? 'block' : 'none'};">
            <div class="settings-section-card">
              <h3 class="settings-section-title"><i data-lucide="globe"></i> معلومات الموقع الأساسية</h3>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                <div class="form-group">
                  <label>اسم الموقع (site_name)</label>
                  <input type="text" name="site_name" class="form-control" value="${escapeHTML(s.site_name || '')}" placeholder="9sty.com">
                </div>
                <div class="form-group">
                  <label>عنوان الموقع (site_title)</label>
                  <input type="text" name="site_title" class="form-control" value="${escapeHTML(s.site_title || '')}" placeholder="أخبار المغرب">
                </div>
                <div class="form-group">
                  <label>رابط الموقع</label>
                  <input type="url" name="site_url" class="form-control" value="${escapeHTML(s.site_url || '')}" placeholder="https://9sty.com">
                </div>
                <div class="form-group">
                  <label>البريد الإلكتروني للتواصل</label>
                  <input type="email" name="contact_email" class="form-control" value="${escapeHTML(s.contact_email || '')}" placeholder="contact@9sty.com">
                </div>
              </div>
            </div>

            <div class="settings-section-card">
              <h3 class="settings-section-title"><i data-lucide="image"></i> شعار الموقع (Logo)</h3>
              <div class="settings-media-box">
                <div class="settings-media-preview" id="preview-site-logo">
                  <img src="${escapeHTML(logoSrc)}" alt="Site Logo" onerror="this.style.display='none'">
                </div>
                <div style="flex:1; min-width:240px;">
                  <div style="display:flex; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                    <label class="settings-file-btn" for="input-site-logo-file">
                      <i data-lucide="upload"></i> اختيار ملف الشعار (Select File)
                    </label>
                    <input type="file" id="input-site-logo-file" name="site_logo_file" accept="image/*,.svg" style="display:none;" onchange="previewSettingsImage(this, 'preview-site-logo', 'site-logo-filename', 'site_logo')">
                    <span class="settings-file-name" id="site-logo-filename">PNG, JPG, WEBP, GIF أو SVG (بحد أقصى 5MB)</span>
                  </div>
                  <div class="form-group" style="margin-bottom:0;">
                    <label style="font-size:12px; color:var(--text-muted);">أو رابط الشعار المباشر (اختياري — يتحدث تلقائياً عند رفع ملف)</label>
                    <input type="url" name="site_logo" class="form-control" value="${escapeHTML(s.site_logo || '')}" placeholder="https://cdn.9sty.com/uploads/..." oninput="const img=document.querySelector('#preview-site-logo img'); if(img && this.value) { img.src=this.value; img.style.display='block'; }">
                  </div>
                </div>
              </div>
            </div>

            <div class="settings-section-card">
              <h3 class="settings-section-title"><i data-lucide="share-2"></i> شبكات التواصل الاجتماعي</h3>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                <div class="form-group"><label>Facebook</label><input type="url" name="social_facebook" class="form-control" value="${escapeHTML(s.social_facebook || '')}"></div>
                <div class="form-group"><label>X / Twitter</label><input type="url" name="social_twitter" class="form-control" value="${escapeHTML(s.social_twitter || '')}"></div>
                <div class="form-group"><label>Instagram</label><input type="url" name="social_instagram" class="form-control" value="${escapeHTML(s.social_instagram || '')}"></div>
                <div class="form-group"><label>YouTube</label><input type="url" name="social_youtube" class="form-control" value="${escapeHTML(s.social_youtube || '')}"></div>
                <div class="form-group">
                  <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;">
                    <label style="margin:0;">Telegram (قناة تيليغرام أسفل المقالات)</label>
                    <label style="display:inline-flex;align-items:center;gap:6px;margin:0;cursor:pointer;font-size:12px;font-weight:700;">
                      <input type="hidden" name="social_telegram_enabled" id="val-tg-enabled" value="${s.social_telegram_enabled === '0' ? '0' : '1'}">
                      <input type="checkbox" ${s.social_telegram_enabled === '0' ? '' : 'checked'} onchange="document.getElementById('val-tg-enabled').value = this.checked ? '1' : '0'; this.nextElementSibling.textContent = this.checked ? 'ON' : 'OFF'; this.nextElementSibling.style.color = this.checked ? 'var(--success)' : 'var(--text-faint)';" style="width:15px;height:15px;accent-color:var(--success);cursor:pointer;">
                      <span style="color:${s.social_telegram_enabled === '0' ? 'var(--text-faint)' : 'var(--success)'};">${s.social_telegram_enabled === '0' ? 'OFF' : 'ON'}</span>
                    </label>
                  </div>
                  <input type="url" name="social_telegram" class="form-control" style="direction:ltr;" placeholder="https://t.me/9sty_news" value="${escapeHTML(s.social_telegram || '')}">
                </div>
                <div class="form-group">
                  <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;">
                    <label style="margin:0;">WhatsApp (قناة واتساب أسفل المقالات)</label>
                    <label style="display:inline-flex;align-items:center;gap:6px;margin:0;cursor:pointer;font-size:12px;font-weight:700;">
                      <input type="hidden" name="social_whatsapp_enabled" id="val-wa-enabled" value="${s.social_whatsapp_enabled === '0' ? '0' : '1'}">
                      <input type="checkbox" ${s.social_whatsapp_enabled === '0' ? '' : 'checked'} onchange="document.getElementById('val-wa-enabled').value = this.checked ? '1' : '0'; this.nextElementSibling.textContent = this.checked ? 'ON' : 'OFF'; this.nextElementSibling.style.color = this.checked ? 'var(--success)' : 'var(--text-faint)';" style="width:15px;height:15px;accent-color:var(--success);cursor:pointer;">
                      <span style="color:${s.social_whatsapp_enabled === '0' ? 'var(--text-faint)' : 'var(--success)'};">${s.social_whatsapp_enabled === '0' ? 'OFF' : 'ON'}</span>
                    </label>
                  </div>
                  <input type="url" name="social_whatsapp" class="form-control" style="direction:ltr;" placeholder="https://whatsapp.com/channel/..." value="${escapeHTML(s.social_whatsapp || '')}">
                </div>
                <div class="form-group" style="grid-column:1/-1;">
                  <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;">
                    <label style="margin:0;">Google News (رابط صفحة الموقع في أخبار Google)</label>
                    <label style="display:inline-flex;align-items:center;gap:6px;margin:0;cursor:pointer;font-size:12px;font-weight:700;">
                      <input type="hidden" name="social_google_news_enabled" id="val-gn-enabled" value="${s.social_google_news_enabled === '0' ? '0' : '1'}">
                      <input type="checkbox" ${s.social_google_news_enabled === '0' ? '' : 'checked'} onchange="document.getElementById('val-gn-enabled').value = this.checked ? '1' : '0'; this.nextElementSibling.textContent = this.checked ? 'ON' : 'OFF'; this.nextElementSibling.style.color = this.checked ? 'var(--success)' : 'var(--text-faint)';" style="width:15px;height:15px;accent-color:var(--success);cursor:pointer;">
                      <span style="color:${s.social_google_news_enabled === '0' ? 'var(--text-faint)' : 'var(--success)'};">${s.social_google_news_enabled === '0' ? 'OFF' : 'ON'}</span>
                    </label>
                  </div>
                  <input type="url" name="social_google_news" class="form-control" style="direction:ltr;" placeholder="https://news.google.com/publications/..." value="${escapeHTML(s.social_google_news || '')}">
                </div>
              </div>
            </div>
          </div>

          <!-- ========== TAB 2: SEO & OG IMAGE ========== -->
          <div class="settings-tab-panel" data-tab="seo" style="display:${activeTab === 'seo' ? 'block' : 'none'};">
            <div class="settings-section-card">
              <h3 class="settings-section-title"><i data-lucide="search"></i> إعدادات محركات البحث (SEO)</h3>
              <div class="form-group">
                <label>وصف الموقع لمحركات البحث (Meta Description)</label>
                <textarea name="site_description" class="form-control" rows="3" placeholder="وصف مختصر يظهر في نتائج بحث جوجل...">${escapeHTML(s.site_description || '')}</textarea>
              </div>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                <div class="form-group">
                  <label>الكلمات المفتاحية (Keywords)</label>
                  <input type="text" name="site_keywords" class="form-control" value="${escapeHTML(s.site_keywords || '')}" placeholder="أخبار، المغرب، اقتصاد...">
                </div>
                <div class="form-group">
                  <label>الاستهداف / التخصص (Target)</label>
                  <input type="text" name="target" class="form-control" value="${escapeHTML(s.target || '')}" placeholder="المغرب">
                </div>
              </div>
            </div>

            <div class="settings-section-card">
              <h3 class="settings-section-title"><i data-lucide="image-plus"></i> صورة المشاركة الافتراضية (OpenGraph / SEO Image)</h3>
              <div class="settings-media-box">
                <div class="settings-media-preview" id="preview-seo-image">
                  <img src="${escapeHTML(seoImgSrc)}" alt="SEO Image" onerror="this.style.display='none'">
                </div>
                <div style="flex:1; min-width:240px;">
                  <div style="display:flex; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                    <label class="settings-file-btn" for="input-seo-image-file">
                      <i data-lucide="upload"></i> اختيار صورة المشاركة (Select File)
                    </label>
                    <input type="file" id="input-seo-image-file" name="default_seo_image_file" accept="image/*" style="display:none;" onchange="previewSettingsImage(this, 'preview-seo-image', 'seo-image-filename', 'default_seo_image')">
                    <span class="settings-file-name" id="seo-image-filename">تظهر عند مشاركة رابط الصفحة الرئيسية في فيسبوك وواتساب</span>
                  </div>
                  <div class="form-group" style="margin-bottom:0;">
                    <label style="font-size:12px; color:var(--text-muted);">أو رابط الصورة المباشر (اختياري)</label>
                    <input type="url" name="default_seo_image" class="form-control" value="${escapeHTML(s.default_seo_image || '')}" placeholder="https://cdn.9sty.com/uploads/..." oninput="const img=document.querySelector('#preview-seo-image img'); if(img && this.value) { img.src=this.value; img.style.display='block'; }">
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- ========== TAB 3: EXTERNAL APIS (RESEND + JANABIO + REST API) ========== -->
          <div class="settings-tab-panel" data-tab="apis" style="display:${activeTab === 'apis' ? 'block' : 'none'};">
            <div class="settings-section-card">
              <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
                <h3 class="settings-section-title" style="margin:0;"><i data-lucide="mail"></i> Resend Email API (البريد الإلكتروني)</h3>
                <button type="button" class="btn btn-secondary" onclick="checkResendStatus()" style="padding:6px 12px; font-size:12px; white-space:nowrap;">
                  <i data-lucide="activity"></i> فحص الحالة الآن
                </button>
              </div>
              <div id="resend-status-box" style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; padding:12px 14px; border-radius:10px; border:1px solid var(--border); background:var(--surface); margin-bottom:14px; font-size:13px;">
                <span id="resend-status-text" style="color:var(--text-muted);">جارٍ فحص حالة Resend API...</span>
              </div>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                <div class="form-group" style="grid-column:1/-1;">
                  <label>Resend API Key</label>
                  <input type="text" name="resend_api_key" class="form-control" value="${escapeHTML(s.resend_api_key || '')}" placeholder="re_xxxxxxxxxxxxxxxxx">
                </div>
                <div class="form-group">
                  <label>البريد المرسِل (From Email)</label>
                  <input type="email" name="resend_from_email" class="form-control" value="${escapeHTML(s.resend_from_email || '')}" placeholder="noreply@9sty.com">
                </div>
                <div class="form-group">
                  <label>اسم المرسِل (From Name)</label>
                  <input type="text" name="resend_from_name" class="form-control" value="${escapeHTML(s.resend_from_name || '')}" placeholder="أخبار المغرب - 9sty.com">
                </div>
                <div class="form-group">
                  <label>إرسال بريد شكر تلقائي عند التعليق</label>
                  <select name="resend_comment_thankyou_enabled" class="form-control">
                    <option value="1" ${(s.resend_comment_thankyou_enabled || '1') === '1' ? 'selected' : ''}>مفعّل (إرسال تلقائي)</option>
                    <option value="0" ${s.resend_comment_thankyou_enabled === '0' ? 'selected' : ''}>معطّل</option>
                  </select>
                </div>
                <div class="form-group">
                  <label>الحد اليومي للإرسال (Resend Daily Quota)</label>
                  <input type="number" name="resend_daily_limit" min="1" max="50000" class="form-control" value="${escapeHTML(s.resend_daily_limit || '100')}" placeholder="100">
                </div>
                <div class="form-group" style="grid-column:1/-1; display:flex; align-items:flex-end; gap:8px;">
                  <div style="flex:1;">
                    <label>اختبار إرسال رسالة عبر Resend</label>
                    <input type="email" id="resend-test-email" class="form-control" value="${escapeHTML(s.contact_email || '')}" placeholder="بريد للاختبار...">
                  </div>
                  <button type="button" class="btn btn-secondary" onclick="testResendEmail()" style="white-space:nowrap;">
                    <i data-lucide="send"></i> إرسال اختبار
                  </button>
                </div>
              </div>
            </div>

            <div class="settings-section-card">
              <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <h3 class="settings-section-title" style="margin:0;"><i data-lucide="shopping-bag"></i> JanaBio Products API (إعلانات المتجر)</h3>
                <button type="button" class="btn btn-secondary" onclick="syncJanabioFromSettings(this)" style="padding:6px 12px; font-size:12px;">
                  <i data-lucide="refresh-cw"></i> مزامنة المنتجات الآن
                </button>
              </div>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                <div class="form-group" style="grid-column:1/-1;">
                  <label>JanaBio API URL</label>
                  <input type="url" name="janabio_api_url" class="form-control" value="${escapeHTML(s.janabio_api_url || '')}" placeholder="https://team.janabio.com/api/products/read">
                </div>
                <div class="form-group">
                  <label>JanaBio API Key</label>
                  <input type="text" name="janabio_api_key" class="form-control" value="${escapeHTML(s.janabio_api_key || '')}">
                </div>
                <div class="form-group">
                  <label>JanaBio API Secret</label>
                  <input type="text" name="janabio_api_secret" class="form-control" value="${escapeHTML(s.janabio_api_secret || '')}">
                </div>
                <div class="form-group" style="grid-column:1/-1;">
                  <label>كود الأفلييت (JanaBio Affiliate Code — ref)</label>
                  <input type="text" name="janabio_affiliate_code" id="janabio-aff-code-input" class="form-control" value="${escapeHTML(s.janabio_affiliate_code !== undefined ? s.janabio_affiliate_code : 'JBDFAE3B')}" placeholder="JBDFAE3B" oninput="const p=document.getElementById('janabio-aff-preview'); if(p){ const v=this.value.trim(); p.textContent = v ? ('https://ma.janabio.com/?ref=' + encodeURIComponent(v)) : 'https://ma.janabio.com/'; }">
                  <small style="font-size:12px; color:var(--text-muted); display:block; margin-top:6px;">
                    يُضاف تلقائياً لجميع روابط منتجات وبنرات JanaBio:
                    <code id="janabio-aff-preview" style="direction:ltr; display:inline-block; background:var(--surface); padding:2px 8px; border-radius:6px; border:1px solid var(--border); font-weight:700; color:var(--brand-600);">https://ma.janabio.com/?ref=${escapeHTML(encodeURIComponent(s.janabio_affiliate_code !== undefined ? s.janabio_affiliate_code : 'JBDFAE3B'))}</code>
                  </small>
                </div>
              </div>
            </div>

            <div class="settings-section-card" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
              <div>
                <h3 class="settings-section-title" style="margin-bottom:4px;"><i data-lucide="key-round"></i> مفاتيح REST API الداخلية (n8n / Automation)</h3>
                <p style="margin:0; font-size:12.5px; color:var(--text-muted);">إنشاء أو إلغاء مفاتيح الـ API الخاصة بموقعك ومشاهدة التوثيق.</p>
              </div>
              <a href="/api-docs" target="_blank" class="btn btn-secondary"><i data-lucide="external-link"></i> إدارة مفاتيح API والتوثيق</a>
            </div>

            <div class="settings-section-card" id="mcp-settings-card">
              <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
                <div>
                  <h3 class="settings-section-title" style="margin-bottom:4px;"><i data-lucide="bot"></i> ربط الذكاء الاصطناعي عبر MCP (AI News &amp; SEO Server)</h3>
                  <p style="margin:0; font-size:12.5px; color:var(--text-muted);">
                    أضف رابط خادم MCP في تطبيق الذكاء الاصطناعي (Claude / ChatGPT / Cursor / Antigravity). عند الاتصال سيفتح الموقع شاشة الموافقة لاختيار الصلاحيات (نشر الأخبار بـ SEO، البنرات، الروابط، الأقسام، الإيميل، الإحصائيات).
                  </p>
                </div>
                <button type="button" class="btn btn-secondary" onclick="loadMcpConnections()" style="padding:6px 12px; font-size:12px;">
                  <i data-lucide="refresh-cw"></i> تحديث الاتصالات
                </button>
              </div>
              <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap; margin-bottom:14px;">
                <input type="text" id="mcp-endpoint-url" readonly class="form-control" value="https://9sty.com/mcp" style="direction:ltr; font-family:monospace; font-weight:700; flex:1; min-width:240px; background:var(--surface);">
                <button type="button" class="btn" onclick="copyMcpEndpoint()" style="white-space:nowrap;">
                  <i data-lucide="copy"></i> نسخ رابط MCP
                </button>
              </div>
              <div id="mcp-connections-list" style="font-size:13px; color:var(--text-muted);">جارٍ تحميل اتصالات الذكاء الاصطناعي...</div>
            </div>
          </div>

          <!-- ========== TAB 4: TRACKING & ADSENSE ========== -->
          <div class="settings-tab-panel" data-tab="tracking" style="display:${activeTab === 'tracking' ? 'block' : 'none'};">
            <div class="settings-section-card">
              <h3 class="settings-section-title"><i data-lucide="bar-chart-3"></i> أكواد التتبع والإعلانات الخارجية</h3>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                <div class="form-group">
                  <label><i class="fa-solid fa-chart-column" style="font-size:14px;vertical-align:middle;"></i> Google Analytics (ID أو كود)</label>
                  <input type="text" name="google_analytics_id" class="form-control" value="${escapeHTML(s.google_analytics_id || '')}" placeholder="G-XXXXX">
                </div>
                <div class="form-group">
                  <label><i class="fa-solid fa-bullseye" style="font-size:14px;vertical-align:middle;"></i> Facebook Pixel (ID أو كود)</label>
                  <input type="text" name="facebook_pixel_id" class="form-control" value="${escapeHTML(s.facebook_pixel_id || '')}" placeholder="1234567890">
                </div>
                <div class="form-group" style="grid-column:1/-1;">
                  <label>كود AdSense العام (adsense_code)</label>
                  <textarea name="adsense_code" class="form-control" rows="4" placeholder="<script async src=...">${escapeHTML(s.adsense_code || '')}</textarea>
                </div>
              </div>
            </div>
          </div>

          <!-- ========== TAB 5: APPEARANCE & COLORS ========== -->
          <div class="settings-tab-panel" data-tab="appearance" style="display:${activeTab === 'appearance' ? 'block' : 'none'};">
            <div style="background:var(--brand-50); border:1px solid var(--brand-100); border-radius:14px; padding:20px;">
              <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; flex-wrap:wrap; gap:10px;">
                <h3 style="font-size:15px; font-weight:800; color:var(--brand-600); margin:0; display:flex; align-items:center; gap:8px;">
                  <i data-lucide="palette"></i> الألوان والمظهر
                </h3>
                <button type="button" onclick="resetThemeColors()" class="btn btn-secondary" style="padding:6px 14px; font-size:12.5px;">
                  <i data-lucide="rotate-ccw"></i> استرجاع الافتراضي
                </button>
              </div>
              <p style="font-size:12.5px; color:var(--text-muted); margin:0 0 16px; line-height:1.6;">
                غيّر ألوان اللوحة مباشرة — تُطبَّق فوراً عند التغيير.
              </p>
              <div id="color-pickers-grid" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(210px, 1fr)); gap:12px;">
                ${renderColorSection(colors)}
              </div>
            </div>
          </div>

          <!-- ========== TAB 6: META ACCOUNTS (FACEBOOK & INSTAGRAM) ========== -->
          <div class="settings-tab-panel" data-tab="meta" style="display:${activeTab === 'meta' ? 'block' : 'none'};">
            <div id="meta-accounts-panel-root">
              <div class="loader-shimmer" style="height:120px;"></div>
            </div>
          </div>

          <div id="settings-main-save-bar" style="margin-top:20px; display:${activeTab === 'meta' ? 'none' : 'flex'}; justify-content:flex-end; gap:10px; padding-top:16px; border-top:1px solid var(--border);">
            <button type="submit" class="btn"><i data-lucide="save"></i> حفظ التغييرات</button>
          </div>
        </form>
      </div>`;

    refreshIcons();
    bindColorPickers();
    checkResendStatus();
    loadMcpConnections();
    if (activeTab === 'meta') loadMetaAccountsPanel();
  }).catch(() => {
    container.innerHTML = `<div class="error-msg">تعذّر جلب الإعدادات</div>`;
  });
}
function checkResendStatus() {
  const box = document.getElementById('resend-status-box');
  const txt = document.getElementById('resend-status-text');
  if (!box || !txt) return;
  txt.textContent = 'جارٍ التحقق من اتصال Resend API...';
  txt.style.color = 'var(--text-muted)';
  fetch('api.php?action=check_resend_status')
    .then(r => r.json())
    .then(d => {
      if (d.ok) {
        box.style.borderColor = '#99f6e4';
        box.style.background = '#f0fdfa';
        txt.style.color = '#0f766e';
        txt.innerHTML = '<i class="fa-solid fa-circle-check" style="font-size:14px;vertical-align:middle;"></i> ' + escapeHTML(d.message || 'Resend API يعمل بنجاح');
      } else {
        box.style.borderColor = '#fecaca';
        box.style.background = '#fef2f2';
        txt.style.color = '#b91c1c';
        txt.innerHTML = '<i class="fa-solid fa-triangle-exclamation" style="font-size:14px;vertical-align:middle;"></i> ' + escapeHTML(d.message || 'Resend API غير جاهز');
      }
    })
    .catch(() => {
      txt.style.color = '#b91c1c';
      txt.textContent = 'تعذّر فحص حالة Resend API';
    });
}

function testResendEmail() {
  const inp = document.getElementById('resend-test-email');
  const to = inp ? inp.value.trim() : '';
  if (!to) {
    showToast('يرجى إدخال بريد إلكتروني للاختبار', 'error');
    return;
  }
  const fd = new FormData();
  fd.append('to', to);
  fetch('api.php?action=test_resend_email', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => showToast(d.message || (d.success ? 'تم الإرسال' : 'فشل الإرسال'), d.success ? 'success' : 'error'))
    .catch(() => showToast('خطأ في الاتصال', 'error'));
}

function copyMcpEndpoint() {
  const inp = document.getElementById('mcp-endpoint-url');
  if (!inp) return;
  const val = inp.value;
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(val).then(() => showToast('تم نسخ رابط MCP بنجاح', 'success'));
  } else {
    inp.select();
    document.execCommand('copy');
    showToast('تم نسخ رابط MCP بنجاح', 'success');
  }
}

function loadMcpConnections() {
  const box = document.getElementById('mcp-connections-list');
  if (!box) return;
  fetch('api.php?action=list_mcp_connections')
    .then(r => r.json())
    .then(d => {
      if (!d.success) {
        box.innerHTML = `<div style="color:#b91c1c;">تعذر تحميل اتصالات MCP</div>`;
        return;
      }
      const urlInp = document.getElementById('mcp-endpoint-url');
      if (urlInp && d.mcp_url) urlInp.value = d.mcp_url;
      const conns = d.connections || [];
      if (!conns.length) {
        box.innerHTML = `<div style="padding:12px; border:1px dashed var(--border); border-radius:10px; text-align:center;">لا توجد تطبيقات ذكاء اصطناعي متصلة حالياً. الصق الرابط أعلاه في تطبيقك (Claude / ChatGPT / Cursor) وستظهر هنا بعد منح الصلاحيات.</div>`;
        return;
      }
      const catalog = d.scopes_catalog || {};
      let html = '<div style="display:flex; flex-direction:column; gap:8px;">';
      conns.forEach(c => {
        const revoked = Boolean(c.revoked_at);
        const scopes = String(c.scopes || '').trim().split(/\s+/).filter(Boolean);
        const badges = scopes.map(sc => {
          const lbl = (catalog[sc] && catalog[sc].label) ? catalog[sc].label.split('(')[0].trim() : sc;
          return `<span class="badge" style="background:var(--brand-50); color:var(--brand-600); font-size:11px; margin:2px;">${escapeHTML(lbl)}</span>`;
        }).join('');
        html += `
          <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; padding:10px 12px; border:1px solid var(--border); border-radius:10px; background:var(--surface); opacity:${revoked ? '0.6' : '1'};">
            <div>
              <div style="font-weight:700; color:var(--text);">
                ${escapeHTML(c.client_name || c.client_id || 'AI Client')}
                ${revoked ? '<span class="badge archived" style="margin-right:6px;">ملغى</span>' : '<span class="badge published" style="margin-right:6px;">نشط</span>'}
              </div>
              <div style="margin-top:4px;">${badges || '<span style="color:var(--text-muted); font-size:11.5px;">بدون صلاحيات</span>'}</div>
              <div style="font-size:11px; color:var(--text-muted); margin-top:4px;">
                آخر استخدام: ${escapeHTML(c.last_used_at || 'لم يُستخدم بعد')} • تاريخ الربط: ${escapeHTML(c.created_at || '')}
              </div>
            </div>
            ${revoked ? '' : `<button type="button" class="btn btn-danger-soft" style="padding:5px 10px; font-size:12px;" onclick="revokeMcpToken(${Number(c.id)})"><i data-lucide="shield-off"></i> إلغاء الاتصال</button>`}
          </div>`;
      });
      html += '</div>';
      box.innerHTML = html;
      refreshIcons();
    })
    .catch(() => {
      box.innerHTML = `<div style="color:#b91c1c;">تعذر الاتصال بالخادم</div>`;
    });
}

function revokeMcpToken(id) {
  if (!confirm('هل تريد إلغاء صلاحيات هذا التطبيق الذكي فوراً؟')) return;
  const fd = new FormData();
  fd.append('id', String(id));
  fetch('api.php?action=revoke_mcp_token', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || 'تم الإلغاء', d.success ? 'success' : 'error');
      loadMcpConnections();
    })
    .catch(() => showToast('خطأ في الاتصال', 'error'));
}

// ---------- Settings -> Meta Accounts (Phase 1) ----------
function loadMetaAccountsPanel() {
  const root = document.getElementById('meta-accounts-panel-root');
  if (!root) return;
  root.innerHTML = '<div class="loader-shimmer" style="height:120px;"></div>';

  fetch('api.php?action=meta_get_config', { cache: 'no-store' })
    .then(r => r.json())
    .then(data => {
      if (!data.success) {
        root.innerHTML = `<div class="error-msg">${escapeHTML(data.message || 'تعذر تحميل إعدادات Meta')}</div>`;
        return;
      }
      const cfg = data.config || {};
      const accounts = data.accounts || [];

      const healthBadge = (acc) => {
        const h = acc.computed_health || acc.token_status || 'valid';
        if (h === 'expired') return '<span class="badge" style="background:#fee2e2;color:#b91c1c;">منتهي الصلاحية</span>';
        if (h === 'expiring') return `<span class="badge draft">ينتهي قريباً (${acc.days_until_expiry} يوم)</span>`;
        if (h === 'error') return '<span class="badge" style="background:#fee2e2;color:#b91c1c;">خطأ في الاتصال</span>';
        return '<span class="badge published">سليم</span>';
      };

      const accRows = accounts.map(acc => {
        const pic = acc.page_picture
          ? `<img src="${escapeHTML(acc.page_picture)}" alt="" style="width:42px;height:42px;border-radius:10px;object-fit:cover;border:1px solid var(--border);flex-shrink:0;">`
          : `<div style="width:42px;height:42px;border-radius:10px;background:#1877F2;display:grid;place-items:center;color:#fff;flex-shrink:0;">${socialIconSvg('facebook', 18)}</div>`;
        const igHtml = acc.ig_user_id
          ? `<div style="display:inline-flex;align-items:center;gap:6px;background:var(--surface-2);border:1px solid var(--border);padding:3px 9px;border-radius:999px;font-size:12px;">
               ${acc.ig_picture ? `<img src="${escapeHTML(acc.ig_picture)}" alt="" style="width:18px;height:18px;border-radius:50%;object-fit:cover;">` : `<span style="color:#E4405F;display:inline-flex;">${socialIconSvg('instagram', 15)}</span>`}
               <span style="direction:ltr;font-weight:700;">@${escapeHTML(acc.ig_username || acc.ig_user_id)}</span>
             </div>`
          : '<span style="color:var(--text-faint);font-size:12px;">غير مرتبط بحساب إنستغرام</span>';
        const expText = acc.token_expires_at ? escapeHTML(acc.token_expires_at) : 'دائم (Page Token)';
        const errLine = acc.token_error ? `<div style="color:#b91c1c;font-size:11.5px;margin-top:4px;">${escapeHTML(acc.token_error)}</div>` : '';

        return `
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:10px;">
                ${pic}
                <div>
                  <div style="font-weight:800;color:var(--text);">${escapeHTML(acc.page_name)}</div>
                  <code style="font-size:11px;color:var(--text-faint);direction:ltr;">ID: ${escapeHTML(acc.page_id)}</code>
                  ${errLine}
                </div>
              </div>
            </td>
            <td>${igHtml}</td>
            <td>
              <div>${healthBadge(acc)}</div>
              <div style="font-size:11px;color:var(--text-faint);margin-top:3px;">الانتهاء: ${expText}</div>
            </td>
            <td>
              <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;font-size:12px;font-weight:700;">
                <input type="checkbox" ${Number(acc.is_enabled) === 1 ? 'checked' : ''} onchange="metaToggleAccount(${Number(acc.id)}, this.checked)" style="width:16px;height:16px;accent-color:var(--success);cursor:pointer;">
                <span>${Number(acc.is_enabled) === 1 ? 'مفعّل' : 'معطّل'}</span>
              </label>
            </td>
            <td>
              <div class="table-actions">
                <button type="button" class="act-btn" onclick="metaTestAccount(${Number(acc.id)}, this)" title="اختبار الاتصال"><i data-lucide="activity"></i></button>
                <button type="button" class="act-btn" onclick="metaRefreshAccount(${Number(acc.id)}, this)" title="تحديث التوكن والبيانات"><i data-lucide="refresh-cw"></i></button>
                <button type="button" class="act-btn del" onclick="metaDisconnectAccount(${Number(acc.id)}, '${escapeJS(acc.page_name)}')" title="فصل الحساب"><i data-lucide="unlink"></i></button>
              </div>
            </td>
          </tr>`;
      }).join('');

      root.innerHTML = `
        <div class="settings-section-card">
          <h3 class="settings-section-title"><i data-lucide="share-2"></i> حسابات Meta (Facebook &amp; Instagram)</h3>
          <p style="font-size:12.5px; color:var(--text-muted); margin:0 0 16px; line-height:1.6;">
            اربط صفحات فيسبوك وحسابات إنستغرام الاحترافية. اكتشف الصفحات تلقائياً باستخدام Meta Access Token. تُحفظ المفاتيح والتوكنات مشفّرة بالكامل ولا تُعرض بعد الحفظ.
          </p>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
            <div class="form-group">
              <label>Meta App ID</label>
              <input type="text" id="meta-app-id" class="form-control" style="direction:ltr;" value="${escapeHTML(cfg.app_id || '')}" placeholder="123456789012345">
            </div>
            <div class="form-group">
              <label>Graph API Version</label>
              <input type="text" id="meta-graph-version" class="form-control" style="direction:ltr;" value="${escapeHTML(cfg.graph_version || 'v27.0')}" placeholder="v27.0">
            </div>
            <div class="form-group">
              <label>App Secret ${cfg.has_app_secret ? `<span class="badge published" style="font-size:10px;margin-right:6px;">محفوظ (${escapeHTML(cfg.app_secret_masked)})</span>` : ''}</label>
              <input type="password" id="meta-app-secret" class="form-control" style="direction:ltr;" autocomplete="new-password" placeholder="${cfg.has_app_secret ? 'اتركه فارغاً للإبقاء على المفتاح المحفوظ' : 'أدخل App Secret'}">
            </div>
            <div class="form-group">
              <label>User Access Token ${cfg.has_user_token ? `<span class="badge published" style="font-size:10px;margin-right:6px;">محفوظ (${escapeHTML(cfg.user_token_masked)})</span>` : ''}</label>
              <input type="password" id="meta-user-token" class="form-control" style="direction:ltr;" autocomplete="new-password" placeholder="${cfg.has_user_token ? 'اتركه فارغاً أو الصق توكن جديد' : 'EAAG...'}">
              ${cfg.user_token_expires_at ? `<small style="font-size:11px;color:var(--text-muted);display:block;margin-top:4px;">انتهاء توكن المستخدم: ${escapeHTML(cfg.user_token_expires_at)} UTC</small>` : ''}
            </div>
          </div>
          <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:8px;">
            <button type="button" class="btn btn-secondary" onclick="metaSaveCredentials(this)"><i data-lucide="save"></i> حفظ بيانات التطبيق</button>
            <button type="button" class="btn" onclick="metaDiscoverAccounts(this)"><i data-lucide="compass"></i> اكتشاف الحسابات (Discover Accounts)</button>
          </div>
          <div id="meta-discover-results" style="margin-top:16px;"></div>
        </div>

        <div class="settings-section-card" style="margin-top:16px;">
          <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
            <h3 class="settings-section-title" style="margin:0;"><i data-lucide="link"></i> الحسابات المرتبطة (${accounts.length})</h3>
            <button type="button" class="btn btn-secondary" style="padding:6px 12px;font-size:12px;" onclick="loadMetaAccountsPanel()"><i data-lucide="refresh-cw"></i> تحديث القائمة</button>
          </div>
          <div class="table-responsive">
            <table>
              <thead>
                <tr>
                  <th>صفحة فيسبوك</th>
                  <th>حساب إنستغرام المرتبط</th>
                  <th>صحة التوكن والانتهاء</th>
                  <th>الحالة</th>
                  <th>إجراءات</th>
                </tr>
              </thead>
              <tbody>
                ${accRows || '<tr><td colspan="5"><div class="empty-state"><i data-lucide="share-2"></i><p>لا توجد صفحات مرتبطة بعد. أدخل بيانات Meta واضغط «اكتشاف الحسابات».</p></div></td></tr>'}
              </tbody>
            </table>
          </div>
        </div>`;

      refreshIcons();
    })
    .catch(() => {
      root.innerHTML = '<div class="error-msg">تعذّر الاتصال بالخادم</div>';
    });
}

function metaSaveCredentials(btn) {
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('meta_app_id', (document.getElementById('meta-app-id')?.value || '').trim());
  fd.append('meta_app_secret', (document.getElementById('meta-app-secret')?.value || '').trim());
  fd.append('meta_user_token', (document.getElementById('meta-user-token')?.value || '').trim());
  fd.append('meta_graph_version', (document.getElementById('meta-graph-version')?.value || 'v27.0').trim());

  const orig = btn.innerHTML;
  btn.disabled = true;
  btn.textContent = 'جارٍ الحفظ...';
  fetch('api.php?action=meta_save_credentials', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      btn.disabled = false;
      btn.innerHTML = orig;
      refreshIcons();
      showToast(d.message || (d.success ? 'تم الحفظ' : 'فشل الحفظ'), d.success ? 'success' : 'error');
      if (d.success) loadMetaAccountsPanel();
    })
    .catch(() => { btn.disabled = false; btn.innerHTML = orig; refreshIcons(); showToast('خطأ في الاتصال', 'error'); });
}

function metaDiscoverAccounts(btn) {
  const box = document.getElementById('meta-discover-results');
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('meta_app_id', (document.getElementById('meta-app-id')?.value || '').trim());
  fd.append('meta_app_secret', (document.getElementById('meta-app-secret')?.value || '').trim());
  fd.append('meta_user_token', (document.getElementById('meta-user-token')?.value || '').trim());

  const orig = btn.innerHTML;
  btn.disabled = true;
  btn.textContent = 'جارٍ اكتشاف الصفحات...';
  if (box) box.innerHTML = '<div class="loader-shimmer" style="height:70px;"></div>';

  fetch('api.php?action=meta_discover_accounts', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      btn.disabled = false;
      btn.innerHTML = orig;
      refreshIcons();
      if (!d.success) {
        if (box) box.innerHTML = `<div class="error-msg">${escapeHTML(d.message || 'فشل الاكتشاف')}</div>`;
        showToast(d.message || 'فشل الاكتشاف', 'error');
        return;
      }
      const pages = d.pages || [];
      const missing = d.missing_permissions || [];
      const warnHtml = missing.length
        ? `<div style="margin-bottom:12px;padding:10px 12px;border-radius:10px;background:#fef3c7;border:1px solid #fcd34d;color:#92400e;font-size:12.5px;">
             <strong>تنبيه صلاحيات ناقصة في التوكن:</strong> <code style="direction:ltr;">${escapeHTML(missing.join(', '))}</code>
           </div>`
        : '';

      if (!pages.length) {
        if (box) box.innerHTML = warnHtml + `<div class="error-msg">${escapeHTML(d.message || 'لم يتم العثور على صفحات.')}</div>`;
        return;
      }

      const cards = pages.map(pg => `
        <label style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px;border:1px solid var(--border);border-radius:12px;background:var(--surface);cursor:pointer;">
          <div style="display:flex;align-items:center;gap:12px;min-width:0;">
            <input type="checkbox" class="meta-disc-cb" value="${escapeHTML(pg.page_id)}" ${pg.already_connected ? 'checked' : ''} style="width:18px;height:18px;accent-color:var(--brand-600);cursor:pointer;">
            ${pg.page_picture ? `<img src="${escapeHTML(pg.page_picture)}" alt="" style="width:44px;height:44px;border-radius:10px;object-fit:cover;border:1px solid var(--border);">` : ''}
            <div style="min-width:0;">
              <div style="font-weight:800;color:var(--text);">${escapeHTML(pg.page_name)} ${pg.already_connected ? '<span class="badge published" style="font-size:10px;margin-right:6px;">مرتبطة</span>' : ''}</div>
              <div style="font-size:12px;color:var(--text-muted);margin-top:2px;">
                ${pg.ig_user_id ? `Instagram: <strong style="direction:ltr;">@${escapeHTML(pg.ig_username || pg.ig_user_id)}</strong>` : 'صفحة فيسبوك فقط (لا يوجد حساب إنستغرام احترافي مرتبط)'}
              </div>
            </div>
          </div>
          <code style="font-size:11px;color:var(--text-faint);direction:ltr;">${escapeHTML(pg.page_id)}</code>
        </label>`).join('');

      if (box) {
        box.innerHTML = `
          ${warnHtml}
          <div style="padding:14px;border-radius:12px;background:var(--brand-50);border:1px solid var(--brand-100);">
            <div style="font-weight:800;margin-bottom:10px;color:var(--brand-600);">اختر الصفحات التي تريد ربطها (${pages.length}):</div>
            <div style="display:flex;flex-direction:column;gap:8px;margin-bottom:12px;">${cards}</div>
            <button type="button" class="btn" onclick="metaConnectSelectedAccounts(this)"><i data-lucide="check-circle"></i> ربط الحسابات المختارة</button>
          </div>`;
        refreshIcons();
      }
      showToast(d.message || 'تم الاكتشاف بنجاح', 'success');
    })
    .catch(() => {
      btn.disabled = false;
      btn.innerHTML = orig;
      refreshIcons();
      if (box) box.innerHTML = '<div class="error-msg">تعذّر الاتصال بالخادم</div>';
    });
}

function metaConnectSelectedAccounts(btn) {
  const ids = Array.from(document.querySelectorAll('.meta-disc-cb:checked')).map(cb => cb.value);
  if (!ids.length) {
    showToast('اختر صفحة واحدة على الأقل', 'error');
    return;
  }
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('page_ids', JSON.stringify(ids));
  const orig = btn.innerHTML;
  btn.disabled = true;
  btn.textContent = 'جارٍ الربط...';
  fetch('api.php?action=meta_connect_accounts', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      btn.disabled = false;
      btn.innerHTML = orig;
      refreshIcons();
      showToast(d.message || (d.success ? 'تم الربط' : 'فشل الربط'), d.success ? 'success' : 'error');
      if (d.success) loadMetaAccountsPanel();
    })
    .catch(() => { btn.disabled = false; btn.innerHTML = orig; showToast('خطأ في الاتصال', 'error'); });
}

function metaToggleAccount(id, enabled) {
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('id', String(id));
  fd.append('is_enabled', enabled ? '1' : '0');
  fetch('api.php?action=meta_toggle_account', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || 'تم التحديث', d.success ? 'success' : 'error');
      loadMetaAccountsPanel();
    })
    .catch(() => showToast('خطأ في الاتصال', 'error'));
}

function metaTestAccount(id, btn) {
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('id', String(id));
  if (btn) btn.disabled = true;
  fetch('api.php?action=meta_test_account', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      if (btn) btn.disabled = false;
      showToast(d.message || (d.success ? 'الاتصال سليم' : 'فشل الاختبار'), d.success ? 'success' : 'error');
      loadMetaAccountsPanel();
    })
    .catch(() => { if (btn) btn.disabled = false; showToast('خطأ في الاتصال', 'error'); });
}

function metaRefreshAccount(id, btn) {
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('id', String(id));
  if (btn) btn.disabled = true;
  fetch('api.php?action=meta_refresh_account', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      if (btn) btn.disabled = false;
      showToast(d.message || (d.success ? 'تم التحديث' : 'فشل التحديث'), d.success ? 'success' : 'error');
      loadMetaAccountsPanel();
    })
    .catch(() => { if (btn) btn.disabled = false; showToast('خطأ في الاتصال', 'error'); });
}

function metaDisconnectAccount(id, pageName) {
  if (!confirm(`هل تريد فصل حساب "${pageName}"؟ (سيتم الاحتفاظ بجميع المنشورات السابقة في السجل)`)) return;
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('id', String(id));
  fetch('api.php?action=meta_disconnect_account', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || 'تم الفصل', d.success ? 'success' : 'error');
      loadMetaAccountsPanel();
    })
    .catch(() => showToast('خطأ في الاتصال', 'error'));
}

// =========================================================================
// SOCIAL POSTS MODULE (LIST, VIEWS SYNC & NEW/EDIT POST WITH LIVE PREVIEW)
// =========================================================================
var socialPostsState = { page: 1, status: '', account_id: '', search: '', viewsPermMissing: false, visiblePostIds: [] };
var socialEditorState = { id: null, media: [], previewTab: 'facebook', accounts: [] };

function socialIconSvg(name, size = 14) {
  const s = Number(size) || 14;
  const base = `width="${s}" height="${s}" viewBox="0 0 24 24" aria-hidden="true" style="display:inline-block;vertical-align:middle;flex-shrink:0;"`;
  switch (name) {
    case 'facebook':
      return `<svg ${base} fill="currentColor"><path d="M14 13.5h2.5l1-4H14v-2c0-1.03 0-2 2-2h1.5V2.14c-.326-.043-1.557-.14-2.857-.14C11.928 2 10 3.657 10 6.7v2.8H7v4h3V22h4v-8.5z"/></svg>`;
    case 'instagram':
      return `<svg ${base} fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>`;
    case 'play':
      return `<svg ${base} fill="currentColor"><path d="M8 5.14v14l11-7-11-7z"/></svg>`;
    case 'eye':
      return `<svg ${base} fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>`;
    case 'globe':
      return `<svg ${base} fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>`;
    case 'thumbs-up':
      return `<svg ${base} fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 10v12"/><path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2h0a3.13 3.13 0 0 1 3 3.88Z"/></svg>`;
    case 'comment':
      return `<svg ${base} fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>`;
    case 'share':
      return `<svg ${base} fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><polyline points="16 6 12 2 8 6"/><line x1="12" y1="2" x2="12" y2="15"/></svg>`;
    case 'heart':
      return `<svg ${base} fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>`;
    case 'send':
      return `<svg ${base} fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>`;
    case 'bookmark':
      return `<svg ${base} fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m19 21-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>`;
    default:
      return '';
  }
}

function formatSocialViewsCount(num) {
  if (num === null || num === undefined || num === '') return null;
  const n = Number(num);
  if (!Number.isFinite(n) || n < 0) return null;
  return n.toLocaleString('en-US');
}

function renderSocialViewsCellHtml(targets) {
  const fbPublished = (targets || []).filter(t => t.platform === 'facebook' && t.status === 'published');
  if (!fbPublished.length) {
    return `<span class="sp-views-empty" title="متاح للمنشورات المنشورة على فيسبوك">—</span>`;
  }
  const withViews = fbPublished.filter(t => t.views_count !== null && t.views_count !== undefined && t.views_count !== '');
  if (!withViews.length) {
    return `<span class="sp-views-empty" title="اضغط تحديث المشاهدات لجلب العدد من فيسبوك">—</span>`;
  }
  const total = withViews.reduce((sum, t) => sum + Number(t.views_count || 0), 0);
  const lastUpd = withViews.map(t => t.views_updated_at).filter(Boolean).sort().pop() || '';
  const tip = lastUpd ? `مشاهدات فيسبوك (آخر تحديث: ${lastUpd})` : 'مشاهدات فيسبوك';
  return `<span class="sp-views-pill" title="${escapeHTML(tip)}">${socialIconSvg('eye', 14)}<span>${escapeHTML(formatSocialViewsCount(total))}</span></span>`;
}

function socialStatusBadge(st) {
  const map = {
    draft: '<span class="badge archived">مسودة</span>',
    pending: '<span class="badge draft">بانتظار الموافقة</span>',
    scheduled: '<span class="badge" style="background:#dbeafe;color:#1d4ed8;">مجدول</span>',
    publishing: '<span class="badge" style="background:#fef3c7;color:#92400e;">جارٍ النشر...</span>',
    published: '<span class="badge published">منشور</span>',
    partial: '<span class="badge" style="background:#ffedd5;color:#c2410c;">نشر جزئي</span>',
    failed: '<span class="badge" style="background:#fee2e2;color:#b91c1c;">فشل النشر</span>'
  };
  return map[st] || `<span class="badge">${escapeHTML(st || '')}</span>`;
}

function renderSocialPosts(container, page = 1) {
  socialPostsState.page = page;
  container.innerHTML = '<div class="card"><div class="loader-shimmer" style="height:100px;"></div></div>';

  const qs = new URLSearchParams({
    action: 'social_list_posts',
    page: String(page),
    per_page: '20',
    status: socialPostsState.status,
    account_id: socialPostsState.account_id,
    search: socialPostsState.search
  });

  fetch('api.php?' + qs.toString(), { cache: 'no-store' })
    .then(r => r.json())
    .then(data => {
      if (!data.success) {
        container.innerHTML = `<div class="error-msg">${escapeHTML(data.message || 'تعذر التحميل')}</div>`;
        return;
      }
      const posts = data.posts || [];
      const accounts = data.accounts || [];
      socialPostsState.visiblePostIds = posts.map(p => Number(p.id));
      const accOpts = '<option value="">كل الصفحات</option>' +
        accounts.map(a => `<option value="${a.id}" ${String(socialPostsState.account_id) === String(a.id) ? 'selected' : ''}>${escapeHTML(a.page_name)}</option>`).join('');

      const staleFbPostIds = [];
      const nowMs = Date.now();

      const rows = posts.map(p => {
        const thumb = p.thumb_url
          ? (p.thumb_type === 'video'
              ? `<div class="sp-thumb sp-thumb-video">${socialIconSvg('play', 18)}</div>`
              : `<div class="sp-thumb"><img src="${escapeHTML(p.thumb_url)}" alt="">${Number(p.media_count) > 1 ? `<span class="sp-thumb-count">+${Number(p.media_count) - 1}</span>` : ''}</div>`)
          : '<div class="sp-thumb sp-thumb-text">نص</div>';

        const excerpt = (p.caption || '').length > 95 ? (p.caption.slice(0, 95) + '...') : (p.caption || '—');
        const srcTag = p.source === 'mcp' ? '<span class="sp-src-tag">MCP</span>' : '';

        const targets = p.targets || [];
        const hasStaleFb = targets.some(t => {
          if (t.platform !== 'facebook' || t.status !== 'published' || !t.remote_post_id) return false;
          if (!t.views_updated_at) return true;
          const ts = Date.parse(String(t.views_updated_at).replace(' ', 'T'));
          return !Number.isFinite(ts) || (nowMs - ts) > 10 * 60 * 1000;
        });
        if (hasStaleFb) staleFbPostIds.push(Number(p.id));

        const targetsHtml = targets.map(t => {
          const isFb = t.platform === 'facebook';
          const icon = socialIconSvg(isFb ? 'facebook' : 'instagram', 14);
          const label = isFb ? 'Facebook' : 'Instagram';
          const stateCls = t.status === 'published'
            ? (isFb ? 'is-fb-live' : 'is-ig-live')
            : (t.status === 'failed' ? 'is-failed' : 'is-pending');
          const title = `${t.page_name || ''} (${label}) — ${t.status}${t.last_error ? ': ' + t.last_error : ''}`;
          const badge = t.permalink
            ? `<a href="${escapeHTML(t.permalink)}" target="_blank" rel="noopener" class="sp-plat-pill ${stateCls}" title="عرض المنشور المباشر — ${escapeHTML(title)}">${icon}<span>${label}</span></a>`
            : `<span class="sp-plat-pill ${stateCls}" title="${escapeHTML(title)}">${icon}<span>${label}</span></span>`;
          const cmtFail = t.comment_status === 'failed'
            ? `<button type="button" class="act-btn warn" style="width:auto;padding:2px 7px;font-size:10.5px;" onclick="socialRetryComment(${Number(t.id)})" title="${escapeHTML(t.comment_error || 'فشل التعليق الأول')}">إعادة التعليق</button>`
            : '';
          return badge + cmtFail;
        }).join('');

        const datesHtml = `
          <div class="sp-date-stack">
            ${p.scheduled_casa ? `<div class="sp-date-sched">جدولة: ${escapeHTML(p.scheduled_casa)}</div>` : ''}
            ${p.published_at ? `<div class="sp-date-pub">${escapeHTML(String(p.published_at).slice(0, 16))}</div>` : ''}
            ${!p.scheduled_casa && !p.published_at ? `<div class="sp-date-muted">${escapeHTML(String(p.created_at || '').slice(0, 16))}</div>` : ''}
          </div>`;

        const canApprove = p.status === 'pending';
        const canPublish = ['draft', 'pending', 'scheduled'].includes(p.status);
        const canRetry = ['failed', 'partial'].includes(p.status);

        return `
          <tr>
            <td style="width:68px;">${thumb}</td>
            <td class="sp-caption-cell">
              <div dir="auto" class="sp-caption-text">${escapeHTML(excerpt)}</div>
              <div class="sp-caption-meta">#${p.id} ${srcTag}${p.first_comment ? ' <span class="sp-meta-dot">•</span> <span class="sp-meta-cmt">تعليق أول</span>' : ''}</div>
            </td>
            <td><div class="sp-plat-group">${targetsHtml || '<span class="sp-views-empty">—</span>'}</div></td>
            <td data-social-views-post="${Number(p.id)}">${renderSocialViewsCellHtml(targets)}</td>
            <td>${socialStatusBadge(p.status)}</td>
            <td>${datesHtml}</td>
            <td>
              <div class="table-actions">
                ${p.status !== 'published' ? `<button class="act-btn" onclick="loadSocialPostEditor(${Number(p.id)}, true)" title="تعديل"><i data-lucide="pencil"></i></button>` : ''}
                <button class="act-btn" onclick="socialDuplicatePost(${Number(p.id)})" title="تكرار كمسودة"><i data-lucide="copy"></i></button>
                ${canApprove ? `<button class="act-btn" style="color:#059669;" onclick="socialApprovePost(${Number(p.id)})" title="موافقة"><i data-lucide="check-circle"></i></button>` : ''}
                ${canPublish ? `<button class="act-btn" style="color:#2563eb;" onclick="socialPublishNow(${Number(p.id)})" title="نشر الآن"><i data-lucide="send"></i></button>` : ''}
                ${canRetry ? `<button class="act-btn warn" onclick="socialPublishNow(${Number(p.id)}, true)" title="إعادة المحاولة للأهداف الفاشلة"><i data-lucide="rotate-cw"></i></button>` : ''}
                <button class="act-btn del" onclick="socialDeletePost(${Number(p.id)})" title="حذف"><i data-lucide="trash-2"></i></button>
              </div>
            </td>
          </tr>`;
      }).join('');

      container.innerHTML = `
        <div class="card sp-list-card">
          <div class="card-header" style="flex-wrap:wrap;gap:12px;">
            <div>
              <h2>منشورات فيسبوك وإنستغرام <span style="color:var(--text-muted);font-size:13px;">(${data.pagination.total})</span></h2>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <button type="button" id="social-sync-views-btn" class="btn btn-secondary" onclick="socialSyncViews(true)" title="تحديث عدد المشاهدات من فيسبوك"><i data-lucide="refresh-cw"></i> تحديث المشاهدات</button>
              <button type="button" class="btn btn-secondary" onclick="settingsActiveTab='meta'; loadSection('settings');"><i data-lucide="settings"></i> حسابات Meta</button>
              <button type="button" class="btn" onclick="loadSocialPostEditor(null, true)"><i data-lucide="plus"></i> منشور جديد</button>
            </div>
          </div>

          <div id="social-views-perm-banner" class="sp-perm-banner" style="display:none;"></div>

          <div class="sp-filter-bar">
            <input type="text" id="social-search-inp" class="form-control" style="flex:1;min-width:190px;" placeholder="بحث في نص المنشورات..." value="${escapeHTML(socialPostsState.search)}" onkeydown="if(event.key==='Enter'){socialPostsState.search=this.value.trim();renderSocialPosts(document.getElementById('main-content'),1);}">
            <select class="form-control" style="width:auto;min-width:150px;" onchange="socialPostsState.status=this.value; renderSocialPosts(document.getElementById('main-content'), 1);">
              <option value="">كل الحالات</option>
              <option value="draft" ${socialPostsState.status === 'draft' ? 'selected' : ''}>مسودة</option>
              <option value="pending" ${socialPostsState.status === 'pending' ? 'selected' : ''}>بانتظار الموافقة</option>
              <option value="scheduled" ${socialPostsState.status === 'scheduled' ? 'selected' : ''}>مجدول</option>
              <option value="published" ${socialPostsState.status === 'published' ? 'selected' : ''}>منشور</option>
              <option value="partial" ${socialPostsState.status === 'partial' ? 'selected' : ''}>نشر جزئي</option>
              <option value="failed" ${socialPostsState.status === 'failed' ? 'selected' : ''}>فشل</option>
            </select>
            <select class="form-control" style="width:auto;min-width:170px;" onchange="socialPostsState.account_id=this.value; renderSocialPosts(document.getElementById('main-content'), 1);">
              ${accOpts}
            </select>
            <button type="button" class="btn btn-secondary" onclick="socialPostsState.search=(document.getElementById('social-search-inp')?.value||'').trim(); renderSocialPosts(document.getElementById('main-content'), 1);"><i data-lucide="search"></i></button>
          </div>

          <div class="table-responsive">
            <table class="sp-list-table">
              <thead>
                <tr>
                  <th>معاينة</th>
                  <th>النص (Caption)</th>
                  <th>المنصات</th>
                  <th>المشاهدات</th>
                  <th>الحالة</th>
                  <th>التاريخ</th>
                  <th>إجراءات</th>
                </tr>
              </thead>
              <tbody>
                ${rows || `<tr><td colspan="7"><div class="empty-state"><i data-lucide="send"></i><p>لا توجد منشورات سوشيال بعد</p><button class="btn" style="margin-top:10px;" onclick="loadSocialPostEditor(null, true)"><i data-lucide="plus"></i> إنشاء أول منشور</button></div></td></tr>`}
              </tbody>
            </table>
          </div>
          ${renderPagination(data.pagination)}
        </div>`;

      refreshIcons();
      bindPagination(container, p => renderSocialPosts(container, p));

      // Silent background sync for stale/unfetched Facebook post views
      if (staleFbPostIds.length > 0 && !socialPostsState.viewsPermMissing) {
        socialSyncViews(false, staleFbPostIds);
      }
    })
    .catch(() => {
      container.innerHTML = '<div class="error-msg">تعذّر تحميل منشورات السوشيال</div>';
    });
}

function socialSyncViews(force = true, explicitPostIds = null) {
  const btn = document.getElementById('social-sync-views-btn');
  const postIds = Array.isArray(explicitPostIds) ? explicitPostIds : (socialPostsState.visiblePostIds || []);
  if (!postIds.length) {
    if (force) showToast('لا توجد منشورات لتحديث مشاهداتها.', 'info');
    return;
  }
  if (force && btn) {
    btn.disabled = true;
    btn.classList.add('is-loading');
  }
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('post_ids', JSON.stringify(postIds));
  if (force) fd.append('force', '1');

  fetch('api.php?action=social_sync_views', {
    method: 'POST',
    headers: { 'X-CSRF-Token': getCsrfToken() },
    body: fd
  })
    .then(r => r.json())
    .then(d => {
      if (d.permission_missing) {
        socialPostsState.viewsPermMissing = true;
        const banner = document.getElementById('social-views-perm-banner');
        if (banner) {
          banner.style.display = 'flex';
          banner.innerHTML = `<span>${escapeHTML(d.message || 'يتطلب جلب المشاهدات صلاحية read_insights في توكن Meta.')}</span>`;
        }
        if (force) showToast(d.message || 'صلاحية read_insights مطلوبة في توكن Meta.', 'error');
        return;
      }
      if (d.updated && typeof d.updated === 'object') {
        const byPost = {};
        Object.values(d.updated).forEach(item => {
          const pid = Number(item.post_id);
          if (!byPost[pid]) byPost[pid] = { total: 0, updated_at: item.views_updated_at || '' };
          byPost[pid].total += Number(item.views_count || 0);
        });
        Object.keys(byPost).forEach(pid => {
          const cell = document.querySelector(`[data-social-views-post="${pid}"]`);
          if (cell) {
            const info = byPost[pid];
            const tip = info.updated_at ? `مشاهدات فيسبوك (آخر تحديث: ${info.updated_at})` : 'مشاهدات فيسبوك';
            cell.innerHTML = `<span class="sp-views-pill" title="${escapeHTML(tip)}">${socialIconSvg('eye', 14)}<span>${escapeHTML(formatSocialViewsCount(info.total))}</span></span>`;
          }
        });
      }
      if (force) {
        showToast(d.message || 'تم تحديث المشاهدات.', d.success ? 'success' : 'error');
      }
    })
    .catch(() => {
      if (force) showToast('تعذر الاتصال بخادم تحديث المشاهدات.', 'error');
    })
    .finally(() => {
      if (force && btn) {
        btn.disabled = false;
        btn.classList.remove('is-loading');
      }
    });
}

function loadSocialPostEditor(id, pushUrl = true) {
  closeMobileMenu();
  document.querySelectorAll('.nav-item').forEach(el => el.classList.remove('active'));
  var menu = document.getElementById('menu-socialposts');
  if (menu) menu.classList.add('active');
  syncActiveSidebarGroup(menu);
  if (pushUrl) {
    pushDashboardPath(id ? ('/dashbarod/social/edit/' + id) : '/dashbarod/social/create');
  }

  document.getElementById('page-title').textContent = id ? ('تعديل منشور سوشيال #' + id) : 'منشور جديد (فيسبوك وإنستغرام)';
  document.getElementById('page-subtitle').textContent = 'اختر الوسائط، اكتب النص، عاين المظهر المباشر، ثم انشر أو جدول';

  const area = document.getElementById('main-content');
  area.innerHTML = '<div class="card"><div class="loader-shimmer" style="height:140px;"></div></div>';
  socialEditorState = { id: id ? Number(id) : null, media: [], previewTab: 'facebook', accounts: [] };

  const promises = [fetch('api.php?action=meta_get_config', { cache: 'no-store' }).then(r => r.json())];
  if (id) {
    promises.push(fetch('api.php?action=social_get_post&id=' + encodeURIComponent(id), { cache: 'no-store' }).then(r => r.json()));
  }

  Promise.all(promises).then(([accData, postData]) => {
    const accounts = ((accData && accData.accounts) || []).filter(a => Number(a.is_enabled) === 1);
    socialEditorState.accounts = accounts;
    const post = (postData && postData.success) ? postData.post : null;
    if (post && Array.isArray(post.media)) {
      socialEditorState.media = post.media;
    }

    const existingTargetSet = {};
    if (post && Array.isArray(post.targets)) {
      post.targets.forEach(t => { existingTargetSet[t.account_id + ':' + t.platform] = true; });
    }

    const pagesHtml = accounts.length
      ? accounts.map(acc => {
          const fbChecked = post ? !!existingTargetSet[acc.id + ':facebook'] : true;
          const igChecked = post ? !!existingTargetSet[acc.id + ':instagram'] : true;
          const pic = acc.page_picture ? `<img src="${escapeHTML(acc.page_picture)}" alt="" style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:1px solid var(--border);">` : '';
          return `
            <div class="sp-page-row">
              <div style="display:flex;align-items:center;gap:10px;min-width:0;">
                ${pic}
                <div style="min-width:0;">
                  <div style="font-weight:800;font-size:13.5px;color:var(--text);">${escapeHTML(acc.page_name)}</div>
                  <div style="font-size:11.5px;color:var(--text-muted);">${acc.ig_user_id ? ('Instagram: @' + escapeHTML(acc.ig_username || acc.ig_user_id)) : 'صفحة فيسبوك فقط'}</div>
                </div>
              </div>
              <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <label class="sp-plat-chip">
                  <input type="checkbox" class="sp-target-cb" data-account-id="${acc.id}" data-platform="facebook" ${fbChecked ? 'checked' : ''} onchange="updateSocialPreview()" style="width:16px;height:16px;accent-color:#1877F2;">
                  <span style="color:#1877F2;display:inline-flex;">${socialIconSvg('facebook', 15)}</span> Facebook
                </label>
                ${acc.ig_user_id ? `
                <label class="sp-plat-chip">
                  <input type="checkbox" class="sp-target-cb" data-account-id="${acc.id}" data-platform="instagram" ${igChecked ? 'checked' : ''} onchange="updateSocialPreview()" style="width:16px;height:16px;accent-color:#E4405F;">
                  <span style="color:#E4405F;display:inline-flex;">${socialIconSvg('instagram', 15)}</span> Instagram
                </label>` : ''}
              </div>
            </div>`;
        }).join('')
      : `<div class="error-msg">لا توجد صفحات Meta مرتبطة ومفعّلة بعد. <a href="javascript:void(0)" onclick="settingsActiveTab='meta'; loadSection('settings');" style="text-decoration:underline;font-weight:800;">اربط صفحتك الآن من الإعدادات ← حسابات Meta</a></div>`;

    const initStatus = post ? (post.status === 'publishing' ? 'publish_now' : post.status) : 'publish_now';

    area.innerHTML = `
      <div class="sp-topbar">
        <div>
          <h2 style="margin:0;font-size:18px;font-weight:800;color:var(--text);">${id ? ('تعديل منشور #' + id) : 'إنشاء منشور سوشيال جديد'}</h2>
          <div style="font-size:12px;color:var(--text-muted);margin-top:2px;">حرر المنشور على اليمين وشاهد المعاينة المباشرة كما سيظهر على فيسبوك وإنستغرام على اليسار</div>
        </div>
        <button type="button" class="btn btn-secondary" onclick="loadSection('socialposts')"><i data-lucide="arrow-right"></i> العودة للقائمة</button>
      </div>

      <form id="social-post-form" onsubmit="submitSocialPost(event)">
        <div class="sp-workspace">
          <!-- RIGHT COLUMN: COMPOSER -->
          <div class="sp-composer-col">
            <!-- 1. MEDIA -->
            <div class="sp-step-card">
              <div class="sp-step-head">
                <h3 class="sp-step-title"><span class="sp-step-num">1</span> الوسائط (صورة، فيديو، أو كاروسيل حتى 10 صور)</h3>
                <button type="button" class="btn btn-secondary" style="padding:5px 11px;font-size:12px;" onclick="openSocialMediaLibraryModal()"><i data-lucide="folder-open"></i> مكتبة الموقع</button>
              </div>
              <div id="social-dropzone" class="sp-dropzone" onclick="document.getElementById('social-media-file-inp').click()">
                <i data-lucide="upload-cloud" style="width:24px;height:24px;color:var(--brand-600);margin-bottom:4px;"></i>
                <div style="font-weight:800;font-size:13px;">اسحب الصور أو الفيديو هنا أو اضغط للاختيار</div>
                <div style="font-size:11.5px;color:var(--text-muted);margin-top:2px;">JPG / PNG / WebP (تتحول تلقائياً لـ JPEG لإنستغرام) أو MP4 / MOV</div>
                <input type="file" id="social-media-file-inp" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime" style="display:none;" onchange="handleSocialMediaUpload(this.files)">
              </div>
              <div id="social-media-list" class="sp-media-grid"></div>
            </div>

            <!-- 2. CAPTION -->
            <div class="sp-step-card">
              <div class="sp-step-head">
                <h3 class="sp-step-title"><span class="sp-step-num">2</span> نص المنشور (Caption)</h3>
                <div style="display:flex;gap:10px;align-items:center;font-size:11.5px;">
                  <span id="social-hashtag-warn" style="font-weight:700;color:var(--text-muted);">0 هاشتاغ</span>
                  <span id="social-char-counter" style="font-weight:700;color:var(--text-muted);">0 / 2200</span>
                </div>
              </div>
              <textarea id="social-caption-inp" class="form-control" rows="5" dir="auto" placeholder="اكتب نص المنشور بالعربية أو الفرنسية مع الإيموجي والهاشتاغات..." oninput="updateSocialPreview()">${escapeHTML(post ? (post.caption || '') : '')}</textarea>
            </div>

            <!-- 3. SELECT PAGE & PLATFORMS -->
            <div class="sp-step-card">
              <div class="sp-step-head">
                <h3 class="sp-step-title"><span class="sp-step-num">3</span> الصفحة والمنصات</h3>
              </div>
              <div style="display:flex;flex-direction:column;gap:8px;">${pagesHtml}</div>
            </div>

            <!-- 4. FIRST COMMENT -->
            <div class="sp-step-card">
              <div class="sp-step-head">
                <h3 class="sp-step-title"><span class="sp-step-num">4</span> التعليق الأول (اختياري)</h3>
                <span style="font-size:11px;color:var(--text-faint);">يُنشر تلقائياً بعد المنشور</span>
              </div>
              <textarea id="social-first-comment-inp" class="form-control" rows="2" dir="auto" placeholder="مثال: اقرأ التفاصيل الكاملة في الرابط: https://9sty.com/..." oninput="updateSocialPreview()">${escapeHTML(post ? (post.first_comment || '') : '')}</textarea>
            </div>

            <!-- 5. STATUS & SCHEDULING -->
            <div class="sp-step-card">
              <div class="sp-step-head">
                <h3 class="sp-step-title"><span class="sp-step-num">5</span> حالة النشر والجدولة</h3>
              </div>
              <select id="social-status-sel" style="display:none;" onchange="toggleSocialScheduleInput()">
                <option value="draft" ${initStatus === 'draft' ? 'selected' : ''}>مسودة</option>
                <option value="publish_now" ${initStatus === 'publish_now' ? 'selected' : ''}>نشر الآن</option>
                <option value="scheduled" ${initStatus === 'scheduled' ? 'selected' : ''}>مجدول</option>
                <option value="pending" ${initStatus === 'pending' ? 'selected' : ''}>بانتظار الموافقة</option>
              </select>
              <div class="sp-status-pills" id="social-status-pills">
                <button type="button" class="sp-status-pill ${initStatus === 'publish_now' ? 'active' : ''}" data-status="publish_now" onclick="selectSocialStatus('publish_now')">🚀 نشر الآن</button>
                <button type="button" class="sp-status-pill ${initStatus === 'scheduled' ? 'active' : ''}" data-status="scheduled" onclick="selectSocialStatus('scheduled')">📅 مجدول</button>
                <button type="button" class="sp-status-pill ${initStatus === 'draft' ? 'active' : ''}" data-status="draft" onclick="selectSocialStatus('draft')">📝 مسودة</button>
                <button type="button" class="sp-status-pill ${initStatus === 'pending' ? 'active' : ''}" data-status="pending" onclick="selectSocialStatus('pending')">⏳ بانتظار الموافقة</button>
              </div>
              <div class="form-group" id="social-schedule-wrap" style="margin:12px 0 0;display:${initStatus === 'scheduled' ? 'block' : 'none'};">
                <label style="font-size:12.5px;">تاريخ ووقت النشر (توقيت الدار البيضاء — Africa/Casablanca)</label>
                <input type="datetime-local" id="social-scheduled-inp" class="form-control" style="direction:ltr;" value="${escapeHTML(post ? (post.scheduled_local || '') : '')}">
              </div>
            </div>

            <!-- SUBMIT BAR -->
            <div class="sp-actions-bar">
              <button type="button" class="btn btn-secondary" onclick="loadSection('socialposts')">إلغاء</button>
              <button type="submit" id="social-save-btn" class="btn"><i data-lucide="send"></i> <span id="social-save-btn-label">نشر الآن</span></button>
            </div>
          </div>

          <!-- LEFT COLUMN: STICKY LIVE PREVIEW -->
          <div class="sp-preview-col">
            <div class="sp-preview-shell">
              <div class="sp-preview-head">
                <div style="display:flex;align-items:center;gap:6px;font-weight:800;font-size:13.5px;color:var(--text);">
                  <i data-lucide="eye" style="width:17px;height:17px;color:var(--brand-600);"></i>
                  معاينة المنشور
                </div>
                <div class="sp-preview-tabs">
                  <button type="button" class="sp-preview-tab fb active" id="prev-tab-fb" onclick="switchSocialPreviewTab('facebook')">${socialIconSvg('facebook', 14)} Facebook</button>
                  <button type="button" class="sp-preview-tab ig" id="prev-tab-ig" onclick="switchSocialPreviewTab('instagram')">${socialIconSvg('instagram', 14)} Instagram</button>
                </div>
              </div>
              <div id="social-live-preview-box"></div>
            </div>
          </div>
        </div>
      </form>`;

    // Drag & Drop handlers
    const dz = document.getElementById('social-dropzone');
    if (dz) {
      dz.addEventListener('dragover', e => { e.preventDefault(); dz.classList.add('is-dragover'); });
      dz.addEventListener('dragleave', () => { dz.classList.remove('is-dragover'); });
      dz.addEventListener('drop', e => {
        e.preventDefault();
        dz.classList.remove('is-dragover');
        if (e.dataTransfer && e.dataTransfer.files) handleSocialMediaUpload(e.dataTransfer.files);
      });
    }

    selectSocialStatus(initStatus);
    renderSocialMediaList();
    updateSocialPreview();
    refreshIcons();
  }).catch(() => {
    area.innerHTML = '<div class="error-msg">تعذّر تحميل محرر المنشور</div>';
  });
}

function selectSocialStatus(val) {
  const sel = document.getElementById('social-status-sel');
  if (sel) sel.value = val;
  document.querySelectorAll('#social-status-pills .sp-status-pill').forEach(btn => {
    btn.classList.toggle('active', btn.dataset.status === val);
  });
  toggleSocialScheduleInput();
  const lbl = document.getElementById('social-save-btn-label');
  if (lbl) {
    const map = {
      publish_now: 'نشر الآن على Meta',
      scheduled: 'حفظ وجدولة المنشور',
      draft: 'حفظ كمسودة',
      pending: 'حفظ بانتظار الموافقة'
    };
    lbl.textContent = map[val] || 'حفظ المنشور';
  }
}

function toggleSocialScheduleInput() {
  const sel = document.getElementById('social-status-sel');
  const wrap = document.getElementById('social-schedule-wrap');
  if (wrap && sel) wrap.style.display = sel.value === 'scheduled' ? 'block' : 'none';
}

function switchSocialPreviewTab(tab) {
  socialEditorState.previewTab = tab;
  document.getElementById('prev-tab-fb')?.classList.toggle('active', tab === 'facebook');
  document.getElementById('prev-tab-ig')?.classList.toggle('active', tab === 'instagram');
  updateSocialPreview();
}

function renderSocialMediaList() {
  const box = document.getElementById('social-media-list');
  if (!box) return;
  const list = socialEditorState.media || [];
  if (!list.length) {
    box.innerHTML = '';
    return;
  }
  box.innerHTML = list.map((m, idx) => `
    <div class="sp-media-tile">
      ${m.media_type === 'video'
        ? `<div style="height:76px;background:#1c3452;color:#f1d025;display:grid;place-items:center;">${socialIconSvg('play', 22)}</div>`
        : `<img src="${escapeHTML(m.public_url)}" alt="">`}
      <div class="sp-media-tile-bar">
        <button type="button" class="act-btn" style="width:20px;height:20px;font-size:10px;" onclick="moveSocialMedia(${idx}, -1)" ${idx === 0 ? 'disabled' : ''} title="تقديم">▶</button>
        <span style="font-weight:800;">${idx + 1}</span>
        <button type="button" class="act-btn" style="width:20px;height:20px;font-size:10px;" onclick="moveSocialMedia(${idx}, 1)" ${idx === list.length - 1 ? 'disabled' : ''} title="تأخير">◀</button>
        <button type="button" class="act-btn del" style="width:20px;height:20px;font-size:11px;" onclick="removeSocialMedia(${idx})" title="إزالة">×</button>
      </div>
    </div>`).join('');
}

function moveSocialMedia(idx, delta) {
  const arr = socialEditorState.media;
  const next = idx + delta;
  if (next < 0 || next >= arr.length) return;
  const tmp = arr[idx];
  arr[idx] = arr[next];
  arr[next] = tmp;
  renderSocialMediaList();
  updateSocialPreview();
}

function removeSocialMedia(idx) {
  socialEditorState.media.splice(idx, 1);
  renderSocialMediaList();
  updateSocialPreview();
}

function handleSocialMediaUpload(fileList) {
  if (!fileList || !fileList.length) return;
  if (socialEditorState.media.length + fileList.length > 10) {
    showToast('الحد الأقصى هو 10 وسائط للكاروسيل', 'error');
    return;
  }
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  Array.from(fileList).forEach(f => fd.append('files[]', f));
  showToast('جارٍ رفع الوسائط...', 'info');
  fetch('api.php?action=social_upload_media', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      if (d.media && d.media.length) {
        socialEditorState.media = socialEditorState.media.concat(d.media);
        renderSocialMediaList();
        updateSocialPreview();
      }
      if (d.errors && d.errors.length) {
        showToast(d.errors.join(' | '), 'error');
      } else if (d.success) {
        showToast('تم رفع الوسائط بنجاح', 'success');
      }
    })
    .catch(() => showToast('خطأ أثناء رفع الوسائط', 'error'));
}

function openSocialMediaLibraryModal() {
  document.getElementById('modal-social-library')?.remove();
  const modal = document.createElement('div');
  modal.id = 'modal-social-library';
  modal.style.cssText = 'position:fixed;inset:0;background:rgba(15,29,46,.65);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;';
  modal.innerHTML = `
    <div class="card" style="width:100%;max-width:720px;max-height:85vh;display:flex;flex-direction:column;padding:18px;">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
        <h3 style="margin:0;font-size:16px;">مكتبة صور الموقع</h3>
        <button type="button" class="act-btn" onclick="document.getElementById('modal-social-library').remove()">×</button>
      </div>
      <div id="social-lib-grid" style="overflow-y:auto;display:grid;grid-template-columns:repeat(auto-fill,minmax(115px,1fr));gap:10px;padding:4px;">
        <div class="loader-shimmer" style="height:100px;grid-column:1/-1;"></div>
      </div>
    </div>`;
  document.body.appendChild(modal);

  fetch('api.php?action=social_media_library')
    .then(r => r.json())
    .then(d => {
      const grid = document.getElementById('social-lib-grid');
      if (!grid) return;
      const items = (d && d.items) || [];
      if (!items.length) {
        grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;color:var(--text-muted);padding:30px;">لا توجد صور في المكتبة</div>';
        return;
      }
      grid.innerHTML = items.map(it => `
        <div onclick="pickSocialLibraryItem('${escapeJS(it.name)}')" style="cursor:pointer;border:1px solid var(--border);border-radius:10px;overflow:hidden;background:var(--surface-2);">
          <img src="${escapeHTML(it.url)}" alt="" loading="lazy" style="width:100%;height:96px;object-fit:cover;display:block;">
        </div>`).join('');
    });
}

function pickSocialLibraryItem(name) {
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('name', name);
  fetch('api.php?action=social_pick_library_media', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      if (!d.success || !d.media) { showToast(d.message || 'تعذر الاختيار', 'error'); return; }
      socialEditorState.media.push(d.media);
      renderSocialMediaList();
      updateSocialPreview();
      document.getElementById('modal-social-library')?.remove();
      showToast('تمت إضافة الصورة من المكتبة', 'success');
    });
}

function formatSocialPreviewText(raw) {
  if (!raw) return '<span style="color:var(--text-faint);">سيظهر نص المنشور هنا كما سيراه المتابعون...</span>';
  return escapeHTML(raw)
    .replace(/(#[\p{L}\p{N}_]+)/gu, '<span class="sp-hashtag">$1</span>')
    .replace(/\r?\n/g, '<br>');
}

function updateSocialPreview() {
  const caption = document.getElementById('social-caption-inp')?.value || '';
  const firstComment = (document.getElementById('social-first-comment-inp')?.value || '').trim();
  const charEl = document.getElementById('social-char-counter');
  const hashEl = document.getElementById('social-hashtag-warn');
  const previewBox = document.getElementById('social-live-preview-box');

  const len = caption.length;
  if (charEl) {
    charEl.textContent = `${len} / 2200`;
    charEl.style.color = len > 2200 ? '#dc2626' : (len > 1900 ? '#d97706' : 'var(--text-muted)');
  }
  const hashtags = (caption.match(/#[\p{L}\p{N}_]+/gu) || []).length;
  if (hashEl) {
    hashEl.textContent = hashtags > 30 ? `⚠️ ${hashtags} هاشتاغ (الحد الأقصى 30)` : `${hashtags} هاشتاغ`;
    hashEl.style.color = hashtags > 30 ? '#dc2626' : 'var(--text-muted)';
  }

  if (!previewBox) return;

  // Prefer the first checked account so preview matches selected Page
  const checkedCb = document.querySelector('.sp-target-cb:checked');
  const checkedAccId = checkedCb ? Number(checkedCb.dataset.accountId) : null;
  const firstAcc = (checkedAccId && socialEditorState.accounts.find(a => Number(a.id) === checkedAccId))
    || socialEditorState.accounts[0]
    || { page_name: '9sty.com', ig_username: '9sty_news', page_picture: '' };

  const isIg = socialEditorState.previewTab === 'instagram';
  const mediaList = socialEditorState.media || [];
  const firstMedia = mediaList[0] || null;
  const safeCaptionHtml = formatSocialPreviewText(caption);

  if (isIg) {
    let igMediaHtml = '<div style="height:240px;background:var(--surface-2);display:grid;place-items:center;color:var(--text-faint);font-size:12.5px;">أضف صورة أو فيديو لمعاينة إنستغرام</div>';
    if (firstMedia) {
      if (firstMedia.media_type === 'video') {
        igMediaHtml = `<div class="sp-ig-media"><video src="${escapeHTML(firstMedia.public_url)}" controls muted playsinline></video><span style="position:absolute;top:10px;left:10px;background:rgba(0,0,0,.72);color:#fff;font-size:11px;padding:3px 9px;border-radius:999px;font-weight:700;">Reel</span></div>`;
      } else {
        igMediaHtml = `<div class="sp-ig-media"><img src="${escapeHTML(firstMedia.public_url)}" alt="">${mediaList.length > 1 ? `<span style="position:absolute;top:10px;left:10px;background:rgba(0,0,0,.72);color:#fff;font-size:11px;padding:3px 9px;border-radius:999px;font-weight:700;">1 / ${mediaList.length}</span>` : ''}</div>`;
      }
    }
    const dotsHtml = mediaList.length > 1
      ? `<div class="sp-ig-dots">${mediaList.slice(0, 6).map((_, i) => `<span class="sp-ig-dot ${i === 0 ? 'active' : ''}"></span>`).join('')}</div>`
      : '';
    const igAvatar = firstAcc.page_picture
      ? `<span class="sp-ig-ring"><img src="${escapeHTML(firstAcc.page_picture)}" alt=""></span>`
      : `<div style="width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,#f09433,#dc2743,#bc1888);color:#fff;display:grid;place-items:center;">${socialIconSvg('instagram', 16)}</div>`;

    previewBox.innerHTML = `
      <div class="sp-ig-card">
        <div class="sp-ig-header">
          <div style="display:flex;align-items:center;gap:9px;">
            ${igAvatar}
            <strong style="font-size:13px;direction:ltr;">${escapeHTML(firstAcc.ig_username || firstAcc.page_name)}</strong>
          </div>
          <span style="color:var(--text-faint);font-weight:900;letter-spacing:1px;">•••</span>
        </div>
        ${igMediaHtml}
        ${dotsHtml}
        <div class="sp-ig-actions">
          <div style="display:flex;gap:14px;align-items:center;">
            ${socialIconSvg('heart', 20)}
            ${socialIconSvg('comment', 20)}
            ${socialIconSvg('send', 19)}
          </div>
          ${socialIconSvg('bookmark', 20)}
        </div>
        <div class="sp-ig-caption" dir="auto">
          <strong style="direction:ltr;margin-left:6px;">${escapeHTML(firstAcc.ig_username || firstAcc.page_name)}</strong>
          ${safeCaptionHtml}
        </div>
        ${firstComment ? `
          <div style="padding:8px 14px 12px;border-top:1px solid rgba(128,128,128,.16);font-size:12.5px;line-height:1.5;" dir="auto">
            <span style="font-size:10.5px;color:var(--text-faint);display:block;margin-bottom:2px;">التعليق الأول (تلقائي بعد النشر)</span>
            <strong style="direction:ltr;margin-left:6px;">${escapeHTML(firstAcc.ig_username || firstAcc.page_name)}</strong>
            ${formatSocialPreviewText(firstComment)}
          </div>` : ''}
      </div>`;
    return;
  }

  // Authentic Facebook Post Preview (exact natural image proportions & FB multi-photo grids)
  let fbMediaHtml = '';
  if (mediaList.length === 1) {
    if (firstMedia.media_type === 'video') {
      fbMediaHtml = `<div class="sp-fb-media-single"><video src="${escapeHTML(firstMedia.public_url)}" controls muted playsinline></video></div>`;
    } else {
      fbMediaHtml = `<div class="sp-fb-media-single"><img src="${escapeHTML(firstMedia.public_url)}" alt=""></div>`;
    }
  } else if (mediaList.length === 2) {
    fbMediaHtml = `<div class="sp-fb-grid-2">${mediaList.map(m => `<img src="${escapeHTML(m.public_url)}" alt="">`).join('')}</div>`;
  } else if (mediaList.length === 3) {
    fbMediaHtml = `<div class="sp-fb-grid-3">
      <img class="sp-g-first" src="${escapeHTML(mediaList[0].public_url)}" alt="">
      <img class="sp-g-sub" src="${escapeHTML(mediaList[1].public_url)}" alt="">
      <img class="sp-g-sub" src="${escapeHTML(mediaList[2].public_url)}" alt="">
    </div>`;
  } else if (mediaList.length >= 4) {
    const extra = mediaList.length - 4;
    fbMediaHtml = `<div class="sp-fb-grid-4">
      ${mediaList.slice(0, 4).map((m, idx) => `
        <div class="sp-g-cell">
          <img src="${escapeHTML(m.public_url)}" alt="">
          ${idx === 3 && extra > 0 ? `<div class="sp-fb-more-overlay">+${extra}</div>` : ''}
        </div>`).join('')}
    </div>`;
  }

  const fbAvatar = firstAcc.page_picture
    ? `<img class="sp-fb-avatar" src="${escapeHTML(firstAcc.page_picture)}" alt="">`
    : `<div class="sp-fb-avatar" style="background:#1877F2;color:#fff;display:grid;place-items:center;">${socialIconSvg('facebook', 18)}</div>`;

  previewBox.innerHTML = `
    <div class="sp-fb-card">
      <div class="sp-fb-header">
        <div class="sp-fb-author">
          ${fbAvatar}
          <div>
            <div class="sp-fb-name">${escapeHTML(firstAcc.page_name)}</div>
            <div class="sp-fb-meta"><span>الآن</span><span>·</span>${socialIconSvg('globe', 12)}</div>
          </div>
        </div>
        <span style="color:#65676b;font-weight:900;letter-spacing:1px;">•••</span>
      </div>
      <div class="sp-fb-caption" dir="auto">${safeCaptionHtml}</div>
      ${fbMediaHtml}
      <div class="sp-fb-stats">
        <span>👍 ❤️ 12</span>
        <span>${firstComment ? '1 تعليق' : '0 تعليقات'} · 0 مشاركة</span>
      </div>
      <div class="sp-fb-actions">
        <div class="sp-fb-act">${socialIconSvg('thumbs-up', 15)} أعجبني</div>
        <div class="sp-fb-act">${socialIconSvg('comment', 15)} تعليق</div>
        <div class="sp-fb-act">${socialIconSvg('share', 15)} مشاركة</div>
      </div>
      ${firstComment ? `
        <div class="sp-fb-first-comment">
          ${firstAcc.page_picture
            ? `<img src="${escapeHTML(firstAcc.page_picture)}" style="width:28px;height:28px;border-radius:50%;object-fit:cover;flex-shrink:0;" alt="">`
            : `<div style="width:28px;height:28px;border-radius:50%;background:#1877F2;color:#fff;display:grid;place-items:center;flex-shrink:0;">${socialIconSvg('facebook', 13)}</div>`}
          <div class="sp-fb-comment-bubble" dir="auto">
            <div style="font-weight:800;font-size:12px;margin-bottom:2px;">${escapeHTML(firstAcc.page_name)} <span style="font-weight:600;font-size:10.5px;color:#1877F2;">• التعليق الأول</span></div>
            <div>${formatSocialPreviewText(firstComment)}</div>
          </div>
        </div>` : ''}
    </div>`;
}

function submitSocialPost(e) {
  e.preventDefault();
  const caption = document.getElementById('social-caption-inp')?.value || '';
  const firstComment = document.getElementById('social-first-comment-inp')?.value || '';
  const status = document.getElementById('social-status-sel')?.value || 'draft';
  const scheduledAt = document.getElementById('social-scheduled-inp')?.value || '';
  const targets = Array.from(document.querySelectorAll('.sp-target-cb:checked')).map(cb => ({
    account_id: Number(cb.dataset.accountId),
    platform: cb.dataset.platform
  }));
  const mediaIds = (socialEditorState.media || []).map(m => Number(m.id));

  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  if (socialEditorState.id) fd.append('id', String(socialEditorState.id));
  fd.append('caption', caption);
  fd.append('first_comment', firstComment);
  fd.append('status', status);
  fd.append('scheduled_at', scheduledAt);
  fd.append('media_ids', JSON.stringify(mediaIds));
  fd.append('targets', JSON.stringify(targets));

  const btn = document.getElementById('social-save-btn');
  const orig = btn.innerHTML;
  btn.disabled = true;
  btn.textContent = 'جارٍ الحفظ...';

  fetch('api.php?action=social_save_post', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      btn.disabled = false;
      btn.innerHTML = orig;
      refreshIcons();
      if (!d.success) { showToast(d.message || 'تعذر الحفظ', 'error'); return; }
      showToast(d.message || 'تم الحفظ بنجاح', 'success');
      loadSection('socialposts');
    })
    .catch(() => { btn.disabled = false; btn.innerHTML = orig; refreshIcons(); showToast('خطأ في الاتصال', 'error'); });
}

function socialDuplicatePost(id) {
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('id', String(id));
  fetch('api.php?action=social_duplicate_post', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || 'تم التكرار', d.success ? 'success' : 'error');
      if (d.success) renderSocialPosts(document.getElementById('main-content'), 1);
    });
}

function socialApprovePost(id) {
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('id', String(id));
  fetch('api.php?action=social_approve_post', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || 'تمت الموافقة', d.success ? 'success' : 'error');
      renderSocialPosts(document.getElementById('main-content'), socialPostsState.page);
    });
}

function socialPublishNow(id, retryOnly = false) {
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('id', String(id));
  if (retryOnly) fd.append('retry_failed_only', '1');
  showToast('جارٍ إرسال المنشور إلى Meta...', 'info');
  fetch('api.php?action=social_publish_post', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || (d.success ? 'تم النشر' : 'تعذر النشر'), d.success ? 'success' : 'error');
      renderSocialPosts(document.getElementById('main-content'), socialPostsState.page);
    })
    .catch(() => showToast('خطأ في الاتصال', 'error'));
}

function socialRetryComment(targetId) {
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('target_id', String(targetId));
  fetch('api.php?action=social_retry_comment', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || 'تمت إعادة المحاولة', d.success ? 'success' : 'error');
      renderSocialPosts(document.getElementById('main-content'), socialPostsState.page);
    });
}

function socialDeletePost(id) {
  if (!confirm('هل تريد حذف هذا المنشور من لوحة التحكم؟\n\nملاحظة: الحذف هنا لا يحذف المنشور من فيسبوك أو إنستغرام إذا كان قد نُشر بالفعل.')) return;
  const fd = new FormData();
  fd.append('_csrf', getCsrfToken());
  fd.append('id', String(id));
  fetch('api.php?action=social_delete_post', { method: 'POST', headers: { 'X-CSRF-Token': getCsrfToken() }, body: fd })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || 'تم الحذف', d.success ? 'success' : 'error');
      renderSocialPosts(document.getElementById('main-content'), socialPostsState.page);
    });
}

// ---------- Email Subscribers & Commenters ----------
var subscribersState = { search: '', source: '', status: '', delivery: '', timer: null };

function onSubscribersSearch(val) {
  subscribersState.search = val;
  clearTimeout(subscribersState.timer);
  subscribersState.timer = setTimeout(() => {
    renderSubscribers(document.getElementById('main-content'), 1, true);
  }, 260);
}

function renderSubscribers(container, page = 1, keepSearchFocus = false) {
  if (!keepSearchFocus) {
    container.innerHTML = `<div class="card"><div class="loader-shimmer" style="height:100px;"></div></div>`;
  }
  const params = new URLSearchParams({
    action: 'get_email_subscribers',
    page: String(page),
    per_page: '25',
    sync: page === 1 && !keepSearchFocus ? '1' : '0',
    search: subscribersState.search,
    source: subscribersState.source,
    status: subscribersState.status,
    delivery: subscribersState.delivery
  });

  fetch('api.php?' + params.toString())
    .then(r => r.json())
    .then(data => {
      if (!data.success) {
        container.innerHTML = `<div class="error-msg">${escapeHTML(data.message)}</div>`;
        return;
      }
      const st = data.stats || {};
      const q = data.queue || { pending: 0, limit: 100, sent_today: 0, remaining: 100 };
      const sourceLabel = {
        subscribe: '<span class="badge published">اشتراك مباشر</span>',
        comment: '<span class="badge draft">من تعليق</span>',
        both: '<span class="badge" style="background:#dbeafe;color:#1d4ed8;">تعليق + اشتراك</span>'
      };
      const statusLabel = {
        active: '<span class="badge published">نشط</span>',
        unsubscribed: '<span class="badge archived">ملغى</span>'
      };

      const renderDeliveryBadge = (sub) => {
        const ds = sub.last_email_status || '';
        const err = sub.last_email_error ? escapeHTML(sub.last_email_error) : '';
        if (!ds) {
          return '<span style="color:var(--text-faint); font-size:12px;">— لم يُرسل بعد</span>';
        }
        if (ds === 'delivered') {
          return '<span class="badge published" title="تم التوصيل عبر Resend"><i class="fa-solid fa-circle-check" style="font-size:12px;vertical-align:middle;"></i> تم التوصيل</span>';
        }
        if (ds === 'sent') {
          return '<span class="badge" style="background:#dbeafe;color:#1d4ed8;" title="تم الإرسال إلى Resend"><i class="fa-solid fa-upload" style="font-size:12px;vertical-align:middle;"></i> مُرسل</span>';
        }
        if (ds === 'delivery_delayed') {
          return '<span class="badge draft" title="تأخير مؤقت في التسليم"><i class="fa-solid fa-hourglass" style="font-size:12px;vertical-align:middle;"></i> متأخر</span>';
        }
        return `<span class="badge" style="background:#fee2e2;color:#b91c1c;" title="${err || escapeHTML(ds)}"><i class="fa-solid fa-circle-xmark" style="font-size:12px;vertical-align:middle;"></i> فشل (${escapeHTML(ds)})</span>${err ? `<div style="font-size:10.5px;color:#b91c1c;margin-top:3px;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${err}">${err}</div>` : ''}`;
      };

      let rows = '';
      (data.subscribers || []).forEach(sub => {
        const toggleIcon = sub.status === 'active' ? 'user-x' : 'user-check';
        const toggleTitle = sub.status === 'active' ? 'إلغاء التفعيل' : 'إعادة التفعيل';
        rows += `
          <tr>
            <td style="color:var(--text-muted); font-weight:600;">#${sub.id}</td>
            <td style="font-weight:700; direction:ltr; text-align:right;">${escapeHTML(sub.email)}</td>
            <td>${escapeHTML(sub.name || '—')}</td>
            <td>${sourceLabel[sub.source] || escapeHTML(sub.source)}</td>
            <td>${statusLabel[sub.status] || escapeHTML(sub.status)}</td>
            <td>${renderDeliveryBadge(sub)}</td>
            <td style="max-width:180px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${escapeHTML(sub.post_title || '—')}</td>
            <td style="color:var(--text-muted); font-size:12px;">${escapeHTML(sub.created_at || '')}</td>
            <td>
              <div class="table-actions">
                ${sub.last_email_id ? `<button class="act-btn" title="تحديث حالة Resend" onclick="refreshSubscriberEmailStatus(${sub.id}, ${page})"><i data-lucide="activity"></i></button>` : ''}
                <button class="act-btn warn" title="${toggleTitle}" onclick="toggleSubscriberStatus(${sub.id}, ${page})"><i data-lucide="${toggleIcon}"></i></button>
                <button class="act-btn del" title="حذف" onclick="deleteSubscriber(${sub.id}, ${page})"><i data-lucide="trash-2"></i></button>
              </div>
            </td>
          </tr>`;
      });

      container.innerHTML = `
        <div class="stats-grid" style="margin-bottom:16px;">
          <div class="stat-card"><div class="stat-label">إجمالي الإيميلات</div><div class="stat-value">${Number(st.total || 0).toLocaleString()}</div></div>
          <div class="stat-card"><div class="stat-label">تم التوصيل (Delivered)</div><div class="stat-value" style="color:#0f766e;">${Number(st.delivered_count || 0).toLocaleString()}</div></div>
          <div class="stat-card"><div class="stat-label">مُرسل (قيد التحقق)</div><div class="stat-value" style="color:#1d4ed8;">${Number(st.sent_count || 0).toLocaleString()}</div></div>
          <div class="stat-card"><div class="stat-label">فشل / مرتد</div><div class="stat-value" style="color:#b91c1c;">${Number(st.failed_count || 0).toLocaleString()}</div></div>
        </div>
        <div class="card" style="margin-bottom:16px;padding:14px 18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
          <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:center;font-size:13.5px;">
            <span><i class="fa-solid fa-chart-column" style="font-size:14px;vertical-align:middle;"></i> <strong>الحصة اليومية:</strong> ${Number(q.sent_today)} / ${Number(q.limit)} <span style="color:var(--text-muted);">(المتبقي اليوم: <strong>${Number(q.remaining)}</strong>)</span></span>
            <span><i class="fa-solid fa-hourglass" style="font-size:14px;vertical-align:middle;"></i> <strong>في قائمة الانتظار:</strong> <strong style="color:${q.pending > 0 ? '#d97706' : '#059669'};">${Number(q.pending)}</strong> بريد</span>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            ${q.pending > 0 ? `<button type="button" class="btn" onclick="processEmailQueue(this, ${page})"><i data-lucide="send"></i> إرسال الدفعة التالية (${Math.min(q.pending, q.remaining)})</button>` : ''}
            ${q.pending > 0 ? `<button type="button" class="btn btn-danger-soft" onclick="clearEmailQueue(${page})"><i data-lucide="trash-2"></i> إفراغ الانتظار</button>` : ''}
          </div>
        </div>
        <div class="card">
          <div class="card-header" style="flex-wrap:wrap; gap:12px;">
            <h2>قاعدة بيانات البريد الإلكتروني <span style="color:var(--text-muted); font-size:13px;">(${data.pagination.total})</span></h2>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
              <button type="button" class="btn btn-secondary" onclick="refreshSubscriberEmailStatus(0, ${page})">
                <i data-lucide="refresh-cw"></i> تحديث حالات Resend
              </button>
              <a class="btn" href="api.php?action=export_email_subscribers" target="_blank">
                <i data-lucide="download"></i> تصدير CSV
              </a>
            </div>
          </div>
          <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:16px;">
            <input type="text" id="subscribers-search" class="form-control" style="flex:1; min-width:200px;" placeholder="بحث بالبريد أو الاسم..." value="${escapeHTML(subscribersState.search)}" oninput="onSubscribersSearch(this.value)">
            <select class="form-control" style="width:auto; min-width:140px;" onchange="subscribersState.source=this.value; renderSubscribers(document.getElementById('main-content'), 1)">
              <option value="">كل المصادر</option>
              <option value="subscribe" ${subscribersState.source === 'subscribe' ? 'selected' : ''}>اشتراك مباشر</option>
              <option value="comment" ${subscribersState.source === 'comment' ? 'selected' : ''}>من تعليق</option>
              <option value="both" ${subscribersState.source === 'both' ? 'selected' : ''}>تعليق + اشتراك</option>
            </select>
            <select class="form-control" style="width:auto; min-width:130px;" onchange="subscribersState.status=this.value; renderSubscribers(document.getElementById('main-content'), 1)">
              <option value="">كل الحالات</option>
              <option value="active" ${subscribersState.status === 'active' ? 'selected' : ''}>نشط</option>
              <option value="unsubscribed" ${subscribersState.status === 'unsubscribed' ? 'selected' : ''}>ملغى</option>
            </select>
            <select class="form-control" style="width:auto; min-width:150px;" onchange="subscribersState.delivery=this.value; renderSubscribers(document.getElementById('main-content'), 1)">
              <option value="">كل حالات الإرسال</option>
              <option value="delivered" ${subscribersState.delivery === 'delivered' ? 'selected' : ''}>تم التوصيل</option>
              <option value="sent" ${subscribersState.delivery === 'sent' ? 'selected' : ''}>مُرسل (قيد التحقق)</option>
              <option value="failed" ${subscribersState.delivery === 'failed' ? 'selected' : ''}>فشل / مرتد</option>
              <option value="none" ${subscribersState.delivery === 'none' ? 'selected' : ''}>لم يُرسل بعد</option>
            </select>
          </div>
          <div class="table-responsive">
            <table>
              <thead><tr>
                <th>ID</th><th>البريد الإلكتروني</th><th>الاسم</th><th>المصدر</th><th>الاشتراك</th><th>حالة Resend</th><th>المقال</th><th>التاريخ</th><th>إجراءات</th>
              </tr></thead>
              <tbody>
                ${rows || `<tr><td colspan="9"><div class="empty-state"><i data-lucide="inbox"></i><p>لا توجد عناوين بريد إلكتروني بعد</p></div></td></tr>`}
              </tbody>
            </table>
          </div>
          ${renderPagination(data.pagination)}
        </div>`;

      if (keepSearchFocus) {
        const sInp = document.getElementById('subscribers-search');
        if (sInp) {
          sInp.focus();
          const len = sInp.value.length;
          sInp.setSelectionRange(len, len);
        }
      }
      refreshIcons();
      bindPagination(container, p => renderSubscribers(container, p));
    })
    .catch(() => {
      container.innerHTML = `<div class="error-msg">تعذّر جلب قائمة المشتركين</div>`;
    });
}

function processEmailQueue(btn, page) {
  const orig = btn ? btn.innerHTML : '';
  if (btn) { btn.disabled = true; btn.innerHTML = 'جارٍ الإرسال...'; }
  fetch('api.php?action=process_email_queue', { method: 'POST' })
    .then(r => r.json())
    .then(d => {
      if (btn) { btn.disabled = false; btn.innerHTML = orig; refreshIcons(); }
      showToast(d.message || 'تم التنفيذ', d.success ? 'success' : 'error');
      renderSubscribers(document.getElementById('main-content'), page);
    })
    .catch(() => {
      if (btn) { btn.disabled = false; btn.innerHTML = orig; refreshIcons(); }
      showToast('خطأ في الاتصال', 'error');
    });
}

function clearEmailQueue(page) {
  if (!confirm('هل تريد إفراغ قائمة الانتظار؟')) return;
  fetch('api.php?action=clear_email_queue', { method: 'POST' })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || 'تم الإفراغ', d.success ? 'success' : 'error');
      if (d.success) renderSubscribers(document.getElementById('main-content'), page);
    });
}

function refreshSubscriberEmailStatus(id, page) {
  const fd = new FormData();
  if (id > 0) fd.append('id', String(id));
  showToast('جارٍ التحقق من حالة الإرسال في Resend...');
  fetch('api.php?action=refresh_subscriber_email_status', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || 'تم التحديث', d.success ? 'success' : 'error');
      if (d.success) renderSubscribers(document.getElementById('main-content'), page);
    })
    .catch(() => showToast('خطأ في الاتصال بـ Resend', 'error'));
}

function toggleSubscriberStatus(id, page) {
  const fd = new FormData();
  fd.append('id', String(id));
  fetch('api.php?action=toggle_email_subscriber_status', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || 'تم التحديث', d.success ? 'success' : 'error');
      if (d.success) renderSubscribers(document.getElementById('main-content'), page);
    });
}

function deleteSubscriber(id, page) {
  if (!confirm('هل تريد حذف هذا البريد الإلكتروني؟')) return;
  const fd = new FormData();
  fd.append('id', String(id));
  fetch('api.php?action=delete_email_subscriber', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      showToast(d.message || 'تم الحذف', d.success ? 'success' : 'error');
      if (d.success) renderSubscribers(document.getElementById('main-content'), page);
    });
}

function saveSettings(e) {
  e.preventDefault();
  const form = document.getElementById('form-settings');
  const fd = new FormData(form);

  // Collect colors from pickers
  const colors = {};
  document.querySelectorAll('#color-pickers-grid input[type="color"]').forEach(inp => {
    colors[inp.dataset.colorKey] = inp.value;
  });

  const btn = form.querySelector('button[type="submit"]');
  const original = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = 'جارٍ الحفظ...';

  Promise.all([
    fetch('api.php?action=save_settings', { method: 'POST', body: fd }).then(r => r.json()),
    fetch('api.php?action=save_color_settings', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(colors)
    }).then(r => r.json())
  ]).then(([settingsRes, colorsRes]) => {
    btn.disabled = false;
    btn.innerHTML = original;
    refreshIcons();
    if (settingsRes.success && colorsRes.success) {
      showToast('تم حفظ الإعدادات والألوان بنجاح');
      // reload to apply persisted values
      setTimeout(() => loadSection('settings'), 400);
    } else {
      showToast((settingsRes.message || '') + ' ' + (colorsRes.message || ''), 'error');
    }
  }).catch(() => {
    btn.disabled = false;
    btn.innerHTML = original;
    refreshIcons();
    showToast('خطأ في الاتصال', 'error');
  });
}
// ---------- Category CRUD ----------
function showAddCategoryModal() {
  document.getElementById('cat-modal-title').textContent = 'إضافة قسم جديد';
  document.getElementById('cat-id').value = '';
  document.getElementById('form-category').reset();
  document.getElementById('cat-show-in-header').value = '1';
  openModal('category');
}
function editCategoryModal(id, name, status, show_in_header, meta_title, meta_desc) {
  document.getElementById('cat-modal-title').textContent = 'تعديل القسم #' + id;
  document.getElementById('cat-id').value = id;
  document.getElementById('cat-name').value = name;
  document.getElementById('cat-status').value = status;
  document.getElementById('cat-show-in-header').value = show_in_header != 0 ? '1' : '0';
  document.getElementById('cat-meta-title').value = meta_title || '';
  document.getElementById('cat-meta-desc').value = meta_desc || '';
  openModal('category');
}
function saveCategory(e) {
  e.preventDefault();
  fetch('api.php?action=save_category', { method: 'POST', body: new FormData(document.getElementById('form-category')) })
    .then(r => r.json()).then(d => {
      if (d.success) { closeModal('category'); showToast(d.message); loadSection('categories'); }
      else showToast(d.message, 'error');
    });
}
function deleteCategory(id) {
  if (!confirm('حذف القسم نهائياً؟')) return;
  var fd = new FormData(); fd.append('id', id);
  fetch('api.php?action=delete_category', { method: 'POST', body: fd })
    .then(r => r.json()).then(d => {
      if (d.success) { showToast(d.message); loadSection('categories'); }
    });
}

// ---------- AdSense CRUD ----------
function showAddAdsenseModal() {
  document.getElementById('ad-modal-title').textContent = 'إضافة مساحة إعلانية';
  document.getElementById('ad-id').value = '';
  document.getElementById('form-adsense').reset();
  document.getElementById('ad-slot-name').readOnly = false;
  document.getElementById('ad-slot-name').style.background = '';
  openModal('adsense');
}
function editAdsenseModal(id, slot_name, client, slot, format, active, code) {
  document.getElementById('ad-modal-title').textContent = 'تعديل الإعلان';
  document.getElementById('ad-id').value = id;
  document.getElementById('ad-slot-name').value = slot_name;
  document.getElementById('ad-slot-name').readOnly = true;
  document.getElementById('ad-slot-name').style.background = 'var(--surface-2)';
  document.getElementById('ad-client').value = client || '';
  document.getElementById('ad-slot').value = slot || '';
  document.getElementById('ad-format').value = format || 'auto';
  document.getElementById('ad-code').value = code || '';
  document.getElementById('ad-active').value = active;
  openModal('adsense');
}
function saveAdsense(e) {
  e.preventDefault();
  fetch('api.php?action=save_adsense', { method: 'POST', body: new FormData(document.getElementById('form-adsense')) })
    .then(r => r.json()).then(d => {
      if (d.success) { closeModal('adsense'); showToast(d.message); loadSection('adsense'); }
      else showToast(d.message, 'error');
    });
}
function deleteAdsense(id) {
  if (!confirm('حذف المساحة الإعلانية؟')) return;
  var fd = new FormData(); fd.append('id', id);
  fetch('api.php?action=delete_adsense', { method: 'POST', body: fd })
    .then(r => r.json()).then(d => {
      if (d.success) { showToast(d.message); loadSection('adsense'); }
    });
}

function showAddBannerModal() {
  document.getElementById('banner-modal-title').textContent = 'إضافة بنر مخصص';
  document.getElementById('banner-id').value = '';
  document.getElementById('form-banner').reset();
  showBannerImagePreview(null);
  openModal('banner');
}

function editBannerModal(id, name, url, price, promo_price, active, img) {
  document.getElementById('banner-modal-title').textContent = 'تعديل البنر #' + id;
  document.getElementById('banner-id').value = id;
  document.getElementById('banner-name').value = name;
  document.getElementById('banner-url').value = url;
  document.getElementById('banner-price').value = price;
  document.getElementById('banner-promo-price').value = promo_price;
  document.getElementById('banner-active').value = active;
  document.getElementById('banner-image-url').value = img && img.startsWith('http') ? img : '';
  if (img) {
    showBannerImagePreview(img.startsWith('http') ? img : 'https://cdn.9sty.com/uploads/' + img);
  } else {
    showBannerImagePreview(null);
  }
  openModal('banner');
}
function saveBanner(e) {
  e.preventDefault();
  fetch('api.php?action=save_banner', { method: 'POST', body: new FormData(document.getElementById('form-banner')) })
    .then(r => r.json()).then(d => {
      if (d.success) { closeModal('banner'); showToast(d.message); loadSection('banners'); }
      else showToast(d.message, 'error');
    });
}
function deleteBanner(id) {
  if (!confirm('نقل البنر إلى سلة المهملات؟')) return;
  var fd = new FormData(); fd.append('id', id);
  fetch('api.php?action=delete_banner', { method: 'POST', body: fd })
    .then(r => r.json()).then(d => {
      if (d.success) { showToast(d.message); loadSection('banners'); }
    });
}

// ---------- User CRUD ----------
function showAddUserModal() {
  document.getElementById('user-modal-title').textContent = 'إضافة مستخدم جديد';
  document.getElementById('user-id').value = '';
  document.getElementById('form-user').reset();
  document.getElementById('user-password').required = true;
  openModal('user');
}
function editUserModal(id, username, email, role) {
  document.getElementById('user-modal-title').textContent = 'تعديل المستخدم #' + id;
  document.getElementById('user-id').value = id;
  document.getElementById('user-username').value = username;
  document.getElementById('user-email').value = email;
  document.getElementById('user-role').value = role;
  document.getElementById('user-password').value = '';
  document.getElementById('user-password').required = false;
  openModal('user');
}
function saveUser(e) {
  e.preventDefault();
  fetch('api.php?action=save_user', { method: 'POST', body: new FormData(document.getElementById('form-user')) })
    .then(r => r.json()).then(d => {
      if (d.success) { closeModal('user'); showToast(d.message); loadSection('users'); }
      else showToast(d.message, 'error');
    });
}
function deleteUser(id) {
  if (!confirm('حذف حساب المستخدم نهائياً؟')) return;
  var fd = new FormData(); fd.append('id', id);
  fetch('api.php?action=delete_user', { method: 'POST', body: fd })
    .then(r => r.json()).then(d => {
      if (d.success) { showToast(d.message); loadSection('users'); }
      else showToast(d.message, 'error');
    });
}

// ---------- Comment CRUD ----------
function editCommentModal(id) {
  fetch('api.php?action=get_comment&id=' + id)
    .then(r => r.json()).then(d => {
      if (d.success) {
        var c = d.comment;
        document.getElementById('comment-id').value = c.id;
        document.getElementById('comment-name').value = c.name || '';
        document.getElementById('comment-status').value = c.status || 'approved';
        document.getElementById('comment-text').value = c.comment || '';
        openModal('comment');
      } else showToast(d.message, 'error');
    });
}
function saveComment(e) {
  e.preventDefault();
  fetch('api.php?action=save_comment', { method: 'POST', body: new FormData(document.getElementById('form-comment')) })
    .then(r => r.json()).then(d => {
      if (d.success) { showToast(d.message); closeModal('comment'); loadSection('comments'); }
      else showToast(d.message, 'error');
    });
}
function toggleHideComment(id) {
  var fd = new FormData(); fd.append('id', id);
  fetch('api.php?action=toggle_hide_comment', { method: 'POST', body: fd })
    .then(r => r.json()).then(d => {
      if (d.success) { showToast(d.message); loadSection('comments'); }
      else showToast(d.message, 'error');
    });
}
function deleteComment(id) {
  if (!confirm('نقل التعليق إلى سلة المهملات؟ (لن يُحذف نهائياً)')) return;
  var fd = new FormData(); fd.append('id', id);
  fetch('api.php?action=delete_comment', { method: 'POST', body: fd })
    .then(r => r.json()).then(d => {
      if (d.success) { showToast(d.message); loadSection('comments'); }
    });
}

// ---------- ShortLink CRUD ----------
function showAddShortLinkModal() {
  document.getElementById('sl-modal-title').textContent = 'إضافة رابط مختصر';
  document.getElementById('sl-id').value = '';
  document.getElementById('form-shortlink').reset();
  openModal('shortlink');
}
function editShortLinkModal(id, code, destination_url) {
  document.getElementById('sl-modal-title').textContent = 'تعديل الرابط #' + id;
  document.getElementById('sl-id').value = id;
  document.getElementById('sl-code').value = code;
  document.getElementById('sl-dest-url').value = destination_url;
  openModal('shortlink');
}
function saveShortLink(e) {
  e.preventDefault();
  fetch('api.php?action=save_short_link', { method: 'POST', body: new FormData(document.getElementById('form-shortlink')) })
    .then(r => r.json()).then(d => {
      if (d.success) { closeModal('shortlink'); showToast(d.message); loadSection('shortlinks'); }
      else showToast(d.message, 'error');
    });
}
function deleteShortLink(id) {
  if (!confirm('نقل الرابط إلى سلة المهملات؟')) return;
  var fd = new FormData(); fd.append('id', id);
  fetch('api.php?action=delete_short_link', { method: 'POST', body: fd })
    .then(r => r.json()).then(d => {
      if (d.success) { showToast(d.message); loadSection('shortlinks'); }
    });
}
function copyShortLinkText(inputId) {
  var input = document.getElementById(inputId);
  input.select(); input.setSelectionRange(0, 99999);
  navigator.clipboard.writeText(input.value)
    .then(() => showToast('تم نسخ الرابط'))
    .catch(() => showToast('فشل النسخ', 'error'));
}

// ---------- Full-page Post Editor ----------
function urlEditPost(id) {
  var url = new URL(window.location.href);
  url.searchParams.set('edit_post', id);
  url.searchParams.delete('new_post');
  window.history.pushState({}, '', url);
  loadPostEditor(id);
}
function urlNewPost() {
  var url = new URL(window.location.href);
  url.searchParams.set('new_post', '1');
  url.searchParams.delete('edit_post');
  window.history.pushState({}, '', url);
  loadPostEditor(null);
}
function loadPostEditor(id, pushUrl = true) {
  closeMobileMenu();
  document.querySelectorAll('.nav-item').forEach(el => el.classList.remove('active'));
  var menu = document.getElementById('menu-posts');
  if (menu) menu.classList.add('active');
  syncActiveSidebarGroup(menu);
  if (pushUrl) {
    pushDashboardPath(id ? ('/dashbarod/news/edit/' + id) : '/dashbarod/news/create');
  }

  document.getElementById('page-title').textContent = id ? 'تعديل الخبر #' + id : 'إضافة خبر جديد';
  document.getElementById('page-subtitle').textContent = 'محرر المقالات والأخبار الاحترافي | صياغة وتنسيق المحتوى';

  var area = document.getElementById('main-content');
  area.innerHTML = `
    <form id="form-post-full" class="post-editor-layout" onsubmit="savePostFull(event)">
      <!-- Main Content Column -->
      <div class="post-editor-main">
        <div class="card editor-main-card">
          <input type="hidden" name="id" id="post-id" value="${id || ''}">
          <div id="post-shortcode-info"></div>

            <!-- Title -->
            <div class="form-group title-form-group">
              <label for="post-title" class="editor-label">عنوان الخبر أو المقال <span class="required-star">*</span></label>
              <input type="text" name="title" id="post-title" class="form-control post-title-input" required placeholder="اكتب عنواناً جذاباً ودقيقاً للخبر..." autocomplete="off">
            </div>

            <!-- Excerpt -->
            <div class="form-group excerpt-form-group">
              <label for="post-excerpt" class="editor-label">مقتطف موجز (المقدمة) <span class="label-hint">يظهر في بطاقات الأخبار ومحركات البحث ومواقع التواصل</span></label>
              <textarea name="excerpt" id="post-excerpt" class="form-control post-excerpt-input" rows="2" placeholder="اكتب مقتطفاً موجزاً في سطرين يلخص فكرة المقال للقارئ..."></textarea>
            </div>

            <!-- Rich Content Editor -->
            <div class="form-group content-form-group">
              <div class="content-header-row">
                <label class="editor-label">محتوى الخبر وتفاصيل المقال <span class="required-star">*</span></label>
                <div class="editor-mode-toggle">
                  <button type="button" class="mode-btn active" id="btn-mode-visual" onclick="setEditorMode('visual')">
                    <i data-lucide="edit-3"></i> محرر مرئي
                  </button>
                  <button type="button" class="mode-btn" id="btn-mode-code" onclick="setEditorMode('code')">
                    <i data-lucide="code"></i> كود HTML
                  </button>
                </div>
              </div>

              <div class="rich-editor-container" id="rich-editor-box">
                <!-- Professional Rich Editor Toolbar -->
                <div class="editor-toolbar" id="editor-toolbar" role="toolbar" aria-label="أدوات تنسيق المحتوى">
                  <!-- Headings Group: H1, H2, H3, P -->
                  <div class="toolbar-group">
                    <button type="button" class="tb-btn tb-heading" data-command="formatBlock" data-value="H1" title="عنوان رئيسي (H1)">
                      <span>H1</span>
                    </button>
                    <button type="button" class="tb-btn tb-heading" data-command="formatBlock" data-value="H2" title="عنوان فرعي (H2)">
                      <span>H2</span>
                    </button>
                    <button type="button" class="tb-btn tb-heading" data-command="formatBlock" data-value="H3" title="عنوان ثانوي (H3)">
                      <span>H3</span>
                    </button>
                    <button type="button" class="tb-btn tb-heading" data-command="formatBlock" data-value="P" title="فقرة عادية (P)">
                      <span>P</span>
                    </button>
                  </div>

                  <div class="toolbar-divider"></div>

                  <!-- Text Formatting: Bold, Italic, Underline, Strikethrough -->
                  <div class="toolbar-group">
                    <button type="button" class="tb-btn" data-command="bold" title="خط عريض (Bold)">
                      <i data-lucide="bold"></i>
                    </button>
                    <button type="button" class="tb-btn" data-command="italic" title="خط مائل (Italic)">
                      <i data-lucide="italic"></i>
                    </button>
                    <button type="button" class="tb-btn" data-command="underline" title="تسطير (Underline)">
                      <i data-lucide="underline"></i>
                    </button>
                    <button type="button" class="tb-btn" data-command="strikeThrough" title="يتوسطه خط (Strikethrough)">
                      <i data-lucide="strikethrough"></i>
                    </button>
                  </div>

                  <div class="toolbar-divider"></div>

                  <!-- Structure: Lists, Quote, HR -->
                  <div class="toolbar-group">
                    <button type="button" class="tb-btn" data-command="insertUnorderedList" title="قائمة نقطية (List •)">
                      <i data-lucide="list"></i>
                    </button>
                    <button type="button" class="tb-btn" data-command="insertOrderedList" title="قائمة مرقمة (Numbered List 1.)">
                      <i data-lucide="list-ordered"></i>
                    </button>
                    <button type="button" class="tb-btn" data-command="formatBlock" data-value="BLOCKQUOTE" title="اقتباس متميز (Quote)">
                      <i data-lucide="quote"></i>
                    </button>
                    <button type="button" class="tb-btn" data-command="insertHorizontalRule" title="خط فاصل أفقي (Divider)">
                      <i data-lucide="minus"></i>
                    </button>
                  </div>

                  <div class="toolbar-divider"></div>

                  <!-- Links: A Tag, Unlink -->
                  <div class="toolbar-group">
                    <button type="button" class="tb-btn" id="tb-btn-link" onclick="promptInsertLink()" title="إدراج رابط (Link a)">
                      <i data-lucide="link"></i>
                    </button>
                    <button type="button" class="tb-btn" data-command="unlink" title="إزالة الرابط (Unlink)">
                      <i data-lucide="unlink"></i>
                    </button>
                  </div>

                  <div class="toolbar-divider"></div>

                  <!-- Alignment -->
                  <div class="toolbar-group">
                    <button type="button" class="tb-btn" data-command="justifyRight" title="محاذاة لليمين">
                      <i data-lucide="align-right"></i>
                    </button>
                    <button type="button" class="tb-btn" data-command="justifyCenter" title="توسيط النص">
                      <i data-lucide="align-center"></i>
                    </button>
                    <button type="button" class="tb-btn" data-command="justifyLeft" title="محاذاة لليسار">
                      <i data-lucide="align-left"></i>
                    </button>
                  </div>

                  <div class="toolbar-divider"></div>

                  <!-- Utility: Clear formatting, Undo, Redo -->
                  <div class="toolbar-group">
                    <button type="button" class="tb-btn" data-command="removeFormat" title="مسح التنسيق">
                      <i data-lucide="eraser"></i>
                    </button>
                    <button type="button" class="tb-btn" data-command="undo" title="تراجع (Ctrl+Z)">
                      <i data-lucide="undo"></i>
                    </button>
                    <button type="button" class="tb-btn" data-command="redo" title="إعادة (Ctrl+Y)">
                      <i data-lucide="redo"></i>
                    </button>
                  </div>
                </div>

                <!-- Visual Contenteditable Editor Surface -->
                <div id="post-editor-surface" class="editor-surface" contenteditable="true" spellcheck="false" placeholder="اكتب تفاصيل ومحتوى الخبر هنا بكل احترافية..."></div>

                <!-- Textarea Code (auto-synced) -->
                <textarea name="content" id="post-content" class="editor-textarea-code" style="display:none;" required placeholder="اكتب كود HTML أو النص هنا..."></textarea>

                <!-- Status & Counters Footer -->
                <div class="editor-footer">
                  <div class="editor-stats">
                    <span id="stat-words"><i data-lucide="file-text"></i> <strong>0</strong> كلمة</span>
                    <span class="stat-sep">•</span>
                    <span id="stat-chars"><strong>0</strong> حرف</span>
                    <span class="stat-sep">•</span>
                    <span id="stat-reading-time"><i data-lucide="clock"></i> قراءة في <strong>1</strong> دقيقة</span>
                  </div>
                  <div class="editor-tip">
                    <span>نصيحة: استخدم العناوين <strong>H2</strong> و <strong>H3</strong> لتنظيم المقال وتسهيل القراءة</span>
                  </div>
                </div>
              </div>
            </div>
        </div>
      </div>

      <!-- Sidebar Meta & Actions Column -->
      <div class="post-editor-sidebar">
        <!-- Publishing Settings Card -->
        <div class="card meta-card">
          <div class="card-header-clean">
            <div class="card-title-wrap">
              <i data-lucide="send" style="color:var(--brand-600);"></i>
              <h3>إعدادات النشر</h3>
            </div>
            <span class="badge published" id="post-status-badge">منشور للعموم</span>
          </div>

          <div class="form-group" style="margin-top:14px;">
            <label for="post-status" class="editor-label">حالة المقال</label>
            <select name="status" id="post-status" form="form-post-full" class="form-control" onchange="updateStatusBadge(this.value)">
              <option value="published">منشور للعموم (Published)</option>
              <option value="draft">مسودة خاصة (Draft)</option>
              <option value="archived">مؤرشف (Archived)</option>
            </select>
          </div>

          <div class="form-group">
            <label for="post-category" class="editor-label">تصنيف المقال (القسم) <span class="required-star">*</span></label>
            <select name="category_id" id="post-category" form="form-post-full" class="form-control" required></select>
          </div>

          <div class="form-group">
            <label for="post-notify-email" class="editor-label">إشعار المشتركين عبر البريد (Resend)</label>
            <select name="notify_email_subscribers" id="post-notify-email" form="form-post-full" class="form-control">
              <option value="0">لا — لا ترسل إشعاراً بريدياً</option>
              <option value="1">نعم — أرسل المقال للمشتركين النشطين</option>
            </select>
          </div>

          <div class="meta-actions">
            <button type="submit" form="form-post-full" class="btn btn-primary-publish">
              <i data-lucide="check-circle"></i> حفظ وتحديث الخبر
            </button>
            <button type="button" class="btn btn-secondary btn-cancel-edit" onclick="cancelPostEdit()">
              <i data-lucide="x"></i> إلغاء ورجوع
            </button>
          </div>
        </div>

        <!-- Featured Image Card with LIVE PREVIEW -->
        <div class="card meta-card image-meta-card">
          <div class="card-header-clean">
            <div class="card-title-wrap">
              <i data-lucide="image" style="color:#2563eb;"></i>
              <h3>صورة الغلاف (Featured Image)</h3>
            </div>
          </div>

          <div class="image-upload-wrapper">
            <!-- Live Preview Container -->
            <div id="post-image-preview" class="post-image-preview-box" onclick="document.getElementById('post-image').click()" title="اضغط لاختيار صورة">
              <div class="empty-image-placeholder" id="empty-image-placeholder">
                <i data-lucide="image-plus"></i>
                <span>لا توجد صورة محددة بعد</span>
                <small>اسحب الصورة هنا أو اضغط للاختيار</small>
              </div>
            </div>

            <!-- Upload Controls -->
            <div class="image-input-control">
              <input type="file" name="image" id="post-image" form="form-post-full" class="hidden-file-input" accept="image/jpeg,image/png,image/webp,image/gif">
              <button type="button" class="btn-upload-trigger" onclick="document.getElementById('post-image').click()">
                <i data-lucide="upload-cloud"></i> اختيار صورة من الجهاز
              </button>
              <button type="button" class="btn-danger-soft" id="btn-remove-image" style="display:none;" onclick="clearPostImageSelection(event)">
                <i data-lucide="trash-2"></i> إزالة
              </button>
            </div>

            <div class="image-upload-hint">
              <span>الصيغ المدعومة: WebP, JPG, PNG, GIF (النسبة المثالية 16:9 أو 4:3)</span>
            </div>
          </div>
        </div>
      </div>
    </form>`;

  // Populate Categories
  var select = document.getElementById('post-category');
  select.innerHTML = '<option value="">— اختر القسم —</option>';
  categoriesList.forEach(c => { select.innerHTML += `<option value="${c.id}">${escapeHTML(c.name)}</option>`; });

  // Initialize Rich Text Editor & Live Image Preview handlers
  initRichEditor();
  initImagePreview();

  // If editing an existing post, fetch its data
  if (id) {
    fetch('api.php?action=get_post&id=' + id)
      .then(r => r.json()).then(d => {
        if (!d.success) { showToast(d.message, 'error'); return; }
        var p = d.post;
        document.getElementById('post-title').value = p.title || '';
        document.getElementById('post-category').value = p.category_id || '';
        document.getElementById('post-status').value = p.status || 'published';
        updateStatusBadge(p.status || 'published');
        document.getElementById('post-excerpt').value = p.excerpt || '';

        var surface = document.getElementById('post-editor-surface');
        var textarea = document.getElementById('post-content');
        var rawContent = p.content || '';
        if (surface) surface.innerHTML = rawContent;
        if (textarea) textarea.value = rawContent;
        updateEditorStats();

        if (p.short_code) {
          var el = document.getElementById('post-shortcode-info');
          el.innerHTML = `
            <div style="background:var(--brand-50); border:1px solid var(--brand-100); border-radius:10px; padding:12px 16px; margin-bottom:16px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
              <div style="display:flex; align-items:center; gap:8px;">
                <i data-lucide="link" style="color:var(--brand-600);"></i>
                <span style="font-weight:700; font-size:13px;">كود المشاركة:</span>
                <code style="background:var(--surface); padding:3px 10px; border-radius:6px; border:1px solid var(--brand-100); font-weight:700; color:var(--brand-600); letter-spacing:1px;">${p.short_code}</code>
              </div>
              <a href="https://9sty.com/s/${p.short_code}" target="_blank" style="color:var(--brand-600); font-weight:600; font-size:12.5px; direction:ltr;">https://9sty.com/s/${p.short_code}</a>
            </div>`;
        }

        if (p.image) {
          renderImagePreview('https://cdn.9sty.com/uploads/' + p.image, p.image, 'الصورة الحالية', false);
        }
        refreshIcons();
      });
  }
  refreshIcons();
}

// ---------- Rich Editor Functionality ----------
function initRichEditor() {
  var surface = document.getElementById('post-editor-surface');
  var textarea = document.getElementById('post-content');
  var toolbar = document.getElementById('editor-toolbar');
  if (!surface || !textarea || !toolbar) return;

  // Toolbar button click commands
  toolbar.querySelectorAll('.tb-btn[data-command]').forEach(btn => {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      var cmd = btn.getAttribute('data-command');
      var val = btn.getAttribute('data-value') || null;

      surface.focus();
      if (cmd === 'formatBlock') {
        document.execCommand('formatBlock', false, '<' + val + '>');
      } else {
        document.execCommand(cmd, false, val);
      }

      // Sync to textarea and stats
      textarea.value = surface.innerHTML;
      updateEditorStats();
    });
  });

  // Sync content on user input
  surface.addEventListener('input', function () {
    textarea.value = surface.innerHTML;
    updateEditorStats();
  });

  // Sync from textarea when editing raw code
  textarea.addEventListener('input', function () {
    surface.innerHTML = textarea.value;
    updateEditorStats();
  });

  updateEditorStats();
}

function updateEditorStats() {
  var surface = document.getElementById('post-editor-surface');
  if (!surface) return;
  var text = surface.innerText || surface.textContent || '';
  var cleanText = text.trim();
  var wordCount = cleanText ? cleanText.split(/\s+/).filter(Boolean).length : 0;
  var charCount = cleanText.length;
  var readingMinutes = Math.max(1, Math.ceil(wordCount / 180));

  var elWords = document.getElementById('stat-words');
  var elChars = document.getElementById('stat-chars');
  var elTime = document.getElementById('stat-reading-time');

  if (elWords) elWords.innerHTML = `<i data-lucide="file-text"></i> <strong>${wordCount}</strong> كلمة`;
  if (elChars) elChars.innerHTML = `<strong>${charCount}</strong> حرف`;
  if (elTime) elTime.innerHTML = `<i data-lucide="clock"></i> قراءة في <strong>${readingMinutes}</strong> دقيقة`;
  refreshIcons();
}

function setEditorMode(mode) {
  var surface = document.getElementById('post-editor-surface');
  var textarea = document.getElementById('post-content');
  var toolbar = document.getElementById('editor-toolbar');
  var btnVisual = document.getElementById('btn-mode-visual');
  var btnCode = document.getElementById('btn-mode-code');

  if (!surface || !textarea) return;

  if (mode === 'code') {
    textarea.value = surface.innerHTML;
    surface.style.display = 'none';
    textarea.style.display = 'block';
    if (toolbar) toolbar.style.opacity = '0.5';
    if (toolbar) toolbar.style.pointerEvents = 'none';
    if (btnVisual) btnVisual.classList.remove('active');
    if (btnCode) btnCode.classList.add('active');
  } else {
    surface.innerHTML = textarea.value;
    textarea.style.display = 'none';
    surface.style.display = 'block';
    if (toolbar) toolbar.style.opacity = '1';
    if (toolbar) toolbar.style.pointerEvents = 'auto';
    if (btnCode) btnCode.classList.remove('active');
    if (btnVisual) btnVisual.classList.add('active');
    surface.focus();
  }
}

function promptInsertLink() {
  var surface = document.getElementById('post-editor-surface');
  if (!surface) return;
  var selection = window.getSelection();
  var selectedText = selection.toString();

  var url = prompt('أدخل رابط الموقع (URL):', 'https://');
  if (!url || url.trim() === '' || url.trim() === 'https://') return;
  url = url.trim();

  surface.focus();
  document.execCommand('createLink', false, url);

  // Sync to textarea and update
  var textarea = document.getElementById('post-content');
  if (textarea) textarea.value = surface.innerHTML;
  updateEditorStats();
}

// ---------- Live Image Preview Functionality ----------
function initImagePreview() {
  var fileInput = document.getElementById('post-image');
  var previewBox = document.getElementById('post-image-preview');
  if (!fileInput || !previewBox) return;

  fileInput.addEventListener('change', function (e) {
    var file = e.target.files && e.target.files[0];
    if (!file) return;

    // Check if it's an image
    if (!file.type.match(/^image\//)) {
      showToast('يرجى اختيار ملف صورة صالح', 'error');
      fileInput.value = '';
      return;
    }

    var reader = new FileReader();
    reader.onload = function (evt) {
      var sizeKb = (file.size / 1024).toFixed(1) + ' KB';
      renderImagePreview(evt.target.result, file.name, sizeKb, true);
    };
    reader.readAsDataURL(file);
  });

  // Drag and drop events
  previewBox.addEventListener('dragover', function (e) {
    e.preventDefault();
    previewBox.classList.add('drag-active');
  });

  previewBox.addEventListener('dragleave', function () {
    previewBox.classList.remove('drag-active');
  });

  previewBox.addEventListener('drop', function (e) {
    e.preventDefault();
    previewBox.classList.remove('drag-active');
    if (e.dataTransfer.files && e.dataTransfer.files[0]) {
      fileInput.files = e.dataTransfer.files;
      var event = new Event('change');
      fileInput.dispatchEvent(event);
    }
  });
}

function renderImagePreview(src, name, metaLabel, isNew) {
  var previewBox = document.getElementById('post-image-preview');
  var btnRemove = document.getElementById('btn-remove-image');
  if (!previewBox) return;

  var badgeText = isNew ? 'معاينة الصورة الجديدة' : 'الصورة الحالية';
  var badgeIcon = isNew ? 'sparkles' : 'check';

  previewBox.innerHTML = `
    <div class="preview-img-container">
      <img src="${src}" class="main-preview-img" alt="${escapeHTML(name || 'غلاف المقال')}">
      <div class="preview-badge-overlay">
        <i data-lucide="${badgeIcon}"></i>
        <span>${badgeText} (${escapeHTML(metaLabel || '')})</span>
      </div>
    </div>
  `;

  if (btnRemove) btnRemove.style.display = 'inline-flex';
  refreshIcons();
}

function clearPostImageSelection(e) {
  if (e) e.stopPropagation();
  var fileInput = document.getElementById('post-image');
  if (fileInput) fileInput.value = '';

  var previewBox = document.getElementById('post-image-preview');
  if (previewBox) {
    previewBox.innerHTML = `
      <div class="empty-image-placeholder" id="empty-image-placeholder">
        <i data-lucide="image-plus"></i>
        <span>لا توجد صورة محددة بعد</span>
        <small>اسحب الصورة هنا أو اضغط للاختيار</small>
      </div>
    `;
  }

  var btnRemove = document.getElementById('btn-remove-image');
  if (btnRemove) btnRemove.style.display = 'none';
  refreshIcons();
}

function updateStatusBadge(val) {
  var badge = document.getElementById('post-status-badge');
  if (!badge) return;
  var map = {
    published: { text: 'منشور للعموم', class: 'badge published' },
    draft: { text: 'مسودة خاصة', class: 'badge draft' },
    archived: { text: 'مؤرشف', class: 'badge archived' }
  };
  var s = map[val] || { text: val, class: 'badge' };
  badge.className = s.class;
  badge.textContent = s.text;
}

function cancelPostEdit() {
  var url = new URL(window.location.href);
  url.searchParams.delete('edit_post');
  url.searchParams.delete('new_post');
  window.history.pushState({}, '', url);
  loadSection('posts');
}

function savePostFull(e) {
  e.preventDefault();
  var form = document.getElementById('form-post-full');
  if (!form) { showToast('تعذر العثور على النموذج', 'error'); return; }

  // Synchronize Rich Text editor content into form textarea
  var surface = document.getElementById('post-editor-surface');
  var textarea = document.getElementById('post-content');
  if (surface && textarea) {
    if (surface.style.display !== 'none') {
      textarea.value = surface.innerHTML;
    } else {
      surface.innerHTML = textarea.value;
    }
  }

  var btn = form.querySelector('button[type="submit"]');
  if (!btn) { showToast('تعذر العثور على زر الحفظ', 'error'); return; }

  var original = btn.innerHTML;
  btn.disabled = true; btn.innerHTML = 'جارٍ الحفظ...';
  fetch('api.php?action=save_post', { method: 'POST', body: new FormData(form) })
    .then(r => r.json()).then(d => {
      if (d.success) { showToast(d.message); cancelPostEdit(); }
      else {
        showToast(d.message, 'error');
        btn.disabled = false; btn.innerHTML = original; refreshIcons();
      }
    })
    .catch(() => {
      showToast('خطأ في الاتصال', 'error');
      btn.disabled = false; btn.innerHTML = original; refreshIcons();
    });
}
function deletePost(id) {
  if (!confirm('حذف الخبر نهائياً؟')) return;
  var fd = new FormData(); fd.append('id', id);
  fetch('api.php?action=delete_post', { method: 'POST', body: fd })
    .then(r => r.json()).then(d => {
      if (d.success) { showToast(d.message); loadSection('posts'); }
      else showToast(d.message, 'error');
    });
}
/* ================= TRASH SECTION ================= */

var trashState = { type: 'all', page: 1, search: '' };

function renderTrash(container) {
  container.innerHTML = `<div class="card"><div class="loader-shimmer" style="height:80px;"></div></div>`;

  var url = `api.php?action=list_trash&type=${trashState.type}&page=${trashState.page}`;
  if (trashState.search) url += `&search=${encodeURIComponent(trashState.search)}`;

  fetch(url)
    .then(r => r.json())
    .then(data => {
      if (!data.success) { container.innerHTML = `<div class="error-msg">${escapeHTML(data.message || 'خطأ')}</div>`; return; }

      var tabs = [
        { id: 'all',        label: 'الكل',              icon: 'trash-2',       count: data.counts.all },
        { id: 'post',       label: 'المقالات',          icon: 'newspaper',     count: data.counts.post },
        { id: 'short_post', label: 'منشورات قصيرة',     icon: 'file-text',     count: data.counts.short_post },
        { id: 'comment',    label: 'التعليقات',         icon: 'message-square',count: data.counts.comment },
        { id: 'short_link', label: 'روابط مختصرة',      icon: 'link-2',        count: data.counts.short_link },
        { id: 'banner',     label: 'بنرات',             icon: 'image',         count: data.counts.banner },
        { id: 'subscriber', label: 'المشتركون والبريد',  icon: 'mail',          count: data.counts.subscriber || 0 }
      ];

      var tabsHtml = tabs.map(t => `
        <button class="analytics-tab-btn ${trashState.type === t.id ? 'active' : ''}" onclick="switchTrashTab('${t.id}')">
          <i data-lucide="${t.icon}"></i> ${t.label}
          <span style="background:var(--surface-2);color:var(--text-muted);padding:1px 7px;border-radius:4px;font-size:10.5px;margin-right:4px;">${t.count}</span>
        </button>`).join('');

      var typeColors = {
        post: 'background:#fef3c7;color:#92400e;',
        short_post: 'background:#dbeafe;color:#1e40af;',
        comment: 'background:#ffe4e6;color:#be123c;',
        short_link: 'background:#d1ebf3;color:#1c3452;',
        banner: 'background:#e0e7ff;color:#4338ca;',
        subscriber: 'background:#ccfbf1;color:#0f766e;'
      };

      var rows = data.items.map(item => {
        var badge = `<span class="badge" style="font-size:10.5px;${typeColors[item.item_type] || ''}">${item.type_label}</span>`;
        var title = escapeHTML(item.name || '—');
        var sub = '';
        if (item.item_type === 'short_link' && item.destination_url) {
          sub = `<div style="font-size:11px;color:var(--text-faint);direction:ltr;text-align:right;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escapeHTML(item.destination_url)}</div>`;
        } else if (item.item_type === 'banner' && item.url) {
          sub = `<div style="font-size:11px;color:var(--text-faint);direction:ltr;text-align:right;">${escapeHTML(item.url)}</div>`;
        } else if (item.item_type === 'comment' && item.email) {
          sub = `<div style="font-size:11px;color:var(--text-faint);">${escapeHTML(item.email)}</div>`;
        } else if (item.item_type === 'subscriber' && item.sub_name) {
          sub = `<div style="font-size:11px;color:var(--text-faint);">${escapeHTML(item.sub_name)}</div>`;
        }

        return `<tr>
          <td>${badge}</td>
          <td style="max-width:320px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
            ${title}${sub}
          </td>
          <td style="color:var(--text-muted);font-size:12px;white-space:nowrap;">${escapeHTML((item.deleted_at || '').substring(0, 16))}</td>
          <td>
            <div class="table-actions">
              <button class="act-btn" onclick="restoreTrashItem('${item.item_type}', ${item.id})" title="استعادة"><i data-lucide="rotate-ccw"></i></button>
              <button class="act-btn del" onclick="deleteTrashForever('${item.item_type}', ${item.id})" title="حذف نهائي"><i data-lucide="trash-2"></i></button>
            </div>
          </td>
        </tr>`;
      }).join('');

      container.innerHTML = `
        <div class="card">
          <div class="card-header">
            <h2>سلة المهملات <span style="color:var(--text-muted);font-size:13px;">(${data.counts.all})</span></h2>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
              <input type="text" class="form-control" id="trash-search" placeholder="بحث..." value="${escapeHTML(trashState.search)}" style="width:220px;font-size:12px;">
              ${data.counts.all > 0 ? `<button class="btn btn-danger" onclick="emptyTrash()" style="padding:8px 14px;font-size:12.5px;"><i data-lucide="trash-2"></i> تفريغ السلة</button>` : ''}
            </div>
          </div>
          <div class="analytics-tabs" style="border-bottom:1px solid var(--border);padding-bottom:12px;margin-bottom:16px;">${tabsHtml}</div>
          <div class="table-responsive">
            <table>
              <thead><tr><th>النوع</th><th>العنصر</th><th>تاريخ الحذف</th><th>إجراءات</th></tr></thead>
              <tbody>${rows || `<tr><td colspan="4"><div class="empty-state"><i data-lucide="trash-2"></i><p>السلة فارغة</p></div></td></tr>`}</tbody>
            </table>
          </div>
          ${renderPagination(data.pagination)}
        </div>`;

      refreshIcons();

      var searchInp = document.getElementById('trash-search');
      if (searchInp) {
        var tmr;
        searchInp.addEventListener('input', function () {
          clearTimeout(tmr);
          tmr = setTimeout(() => {
            trashState.search = this.value.trim();
            trashState.page = 1;
            renderTrash(container);
          }, 300);
        });
      }

      bindPagination(container, p => { trashState.page = p; renderTrash(container); });
    })
    .catch(() => { container.innerHTML = `<div class="error-msg">تعذّر الاتصال</div>`; });
}

function switchTrashTab(type) {
  trashState.type = type;
  trashState.page = 1;
  renderTrash(document.getElementById('main-content'));
}

function restoreTrashItem(itemType, id) {
  var fd = new FormData();
  fd.append('item_type', itemType);
  fd.append('id', id);
  fetch('api.php?action=restore_trash', { method: 'POST', body: fd })
    .then(r => r.json()).then(d => {
      if (d.success) { showToast(d.message); renderTrash(document.getElementById('main-content')); }
      else showToast(d.message || 'خطأ', 'error');
    });
}

function deleteTrashForever(itemType, id) {
  if (!confirm('حذف نهائي؟ لا يمكن التراجع عن هذه العملية!')) return;
  var fd = new FormData();
  fd.append('item_type', itemType);
  fd.append('id', id);
  fetch('api.php?action=delete_forever', { method: 'POST', body: fd })
    .then(r => r.json()).then(d => {
      if (d.success) { showToast(d.message); renderTrash(document.getElementById('main-content')); }
      else showToast(d.message || 'خطأ', 'error');
    });
}

function emptyTrash() {
  if (!confirm('تفريغ السلة بالكامل؟ سيتم حذف كل العناصر نهائياً!')) return;
  fetch('api.php?action=empty_trash', { method: 'POST' })
    .then(r => r.json()).then(d => {
      if (d.success) { showToast(d.message); renderTrash(document.getElementById('main-content')); }
      else showToast(d.message || 'خطأ', 'error');
    });
}

/* ================= BANNER CLICKS DETAILS ================= */

var bannerClicksState = { slug: '', name: '', page: 1 };

function openBannerClicks(slug, name) {
  bannerClicksState = { slug, name, page: 1 };
  var modal = document.getElementById('modal-banner-clicks');
  if (!modal) {
    modal = document.createElement('div');
    modal.id = 'modal-banner-clicks';
    modal.className = 'modal-backdrop';
    modal.innerHTML = `
      <div class="modal" style="max-width:900px;">
        <div class="modal-header">
          <div class="modal-header-left">
            <div class="modal-icon"><i data-lucide="mouse-pointer-click"></i></div>
            <h3>نقرات البنر: <span id="banner-clicks-title"></span></h3>
          </div>
          <button class="modal-close" onclick="closeBannerClicks()"><i data-lucide="x"></i></button>
        </div>
        <div class="modal-body" id="banner-clicks-body">
          <div class="loader-shimmer" style="height:80px;"></div>
        </div>
      </div>`;
    document.body.appendChild(modal);
    modal.addEventListener('click', e => { if (e.target === modal) closeBannerClicks(); });
  }
  document.getElementById('banner-clicks-title').textContent = name;
  modal.classList.add('show');
  refreshIcons();
  loadBannerClicks(1);
}

function closeBannerClicks() {
  var m = document.getElementById('modal-banner-clicks');
  if (m) m.classList.remove('show');
}

function loadBannerClicks(page) {
  bannerClicksState.page = page;
  var body = document.getElementById('banner-clicks-body');
  if (!body) return;
  body.innerHTML = `<div class="loader-shimmer" style="height:80px;"></div>`;

  fetch(`api.php?action=banner_clicks&slug=${encodeURIComponent(bannerClicksState.slug)}&page=${page}`)
    .then(r => r.json())
    .then(data => {
      if (!data.success) { body.innerHTML = `<div class="error-msg">${escapeHTML(data.message || 'خطأ')}</div>`; return; }
      var s = data.summary || {};
      var plLabels = data.placement_labels || {};
      var plChips = (data.placement_breakdown || []).map(pb =>
        `<div class="analytics-stat-chip"><i data-lucide="map-pin" style="color:#6d28d9;width:14px;height:14px;"></i> ${escapeHTML(pb.label)}: <strong>${Number(pb.clicks).toLocaleString('en')}</strong></div>`
      ).join('');
      var rows = (data.clicks || []).map(c => {
        var ref = c.referrer
          ? `<span title="${escapeHTML(c.referrer)}" style="max-width:160px;display:inline-block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;direction:ltr;text-align:right;font-size:12px;color:var(--text-muted);">${escapeHTML(c.referrer.replace(/^https?:\/\//, ''))}</span>`
          : `<span style="color:var(--text-faint);font-size:11px;">مباشر</span>`;
        var pageUrl = c.page_url
          ? `<span title="${escapeHTML(c.page_url)}" style="max-width:210px;display:inline-block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;direction:ltr;font-size:12px;">${escapeHTML(c.page_url)}</span>`
          : '—';
        var plKey = c.placement || 'unknown';
        var plName = plLabels[plKey] || plKey;
        return `<tr>
          <td>#${c.id}</td>
          <td><span class="badge" style="background:var(--brand-50);color:var(--brand-600);border:1px solid var(--brand-100);font-size:11px;">${escapeHTML(plName)}</span></td>
          <td>${pageUrl}</td>
          <td>${ref}</td>
          <td>${escapeHTML(c.device_type || '—')}</td>
          <td><span class="tracking-ip-badge">${escapeHTML(c.ip_hash || '—')}</span></td>
          <td><span class="tracking-time-badge">${escapeHTML(c.clicked_at || '—')}</span></td>
        </tr>`;
      }).join('');

      body.innerHTML = `
        <div class="analytics-summary-bar" style="margin-bottom:16px;flex-wrap:wrap;">
          <div class="analytics-stat-chip"><i data-lucide="mouse-pointer-click" style="color:#2563eb;width:16px;height:16px;"></i> إجمالي: <strong>${(s.total || 0).toLocaleString('en')}</strong></div>
          <div class="analytics-stat-chip"><i data-lucide="users" style="color:#059669;width:16px;height:16px;"></i> IPs فريدة: <strong>${(s.unique_ips || 0).toLocaleString('en')}</strong></div>
          <div class="analytics-stat-chip"><i data-lucide="calendar" style="color:#d97706;width:16px;height:16px;"></i> أيام نشطة: <strong>${(s.active_days || 0)}</strong></div>
          ${plChips}
        </div>
        <div class="table-responsive">
          <table>
            <thead><tr><th>#</th><th>مكان البنر</th><th>الصفحة</th><th>الإحالة</th><th>الجهاز</th><th>IP</th><th>الوقت</th></tr></thead>
            <tbody>${rows || '<tr><td colspan="7" style="text-align:center;padding:30px;color:var(--text-muted)">لا توجد نقرات</td></tr>'}</tbody>
          </table>
        </div>
        ${renderPagination(data.pagination)}`;
      refreshIcons();
      bindPagination(body, p => loadBannerClicks(p));
    })
    .catch(() => { body.innerHTML = `<div class="error-msg">تعذّر التحميل</div>`; });
}
// ---------- Boot ----------
document.addEventListener('DOMContentLoaded', () => {
  applyTheme();
  refreshIcons();

  // MutationObserver to auto-refresh icons on dynamic content

  fetchCategoriesData();
  initBannerImagePreview();
  window.addEventListener('popstate', () => {
    if (!navigateFromCurrentUrl()) {
      loadSection('overview', false);
    }
  });

  if (navigateFromCurrentUrl()) {
    return;
  }

  var urlParams = new URLSearchParams(window.location.search);
  if (urlParams.has('edit_post')) {
    setTimeout(() => loadPostEditor(urlParams.get('edit_post')), 120);
  } else if (urlParams.has('new_post')) {
    setTimeout(() => loadPostEditor(null), 120);
  } else if (urlParams.has('edit_short_post')) {
    setTimeout(() => loadShortPostEditor(urlParams.get('edit_short_post')), 120);
  } else if (urlParams.has('new_short_post')) {
    setTimeout(() => loadShortPostEditor(null), 120);
  } else if (urlParams.get('section') && DASH_SECTION_PATHS[urlParams.get('section')]) {
    loadSection(urlParams.get('section'), true);
  } else {
    loadSection('overview', true);
  }
});
function initBannerImagePreview() {
  var fileInput = document.getElementById('banner-image-file');
  var urlInput = document.getElementById('banner-image-url');
  if (!fileInput || !urlInput) return;

  fileInput.addEventListener('change', function (e) {
    var file = e.target.files && e.target.files[0];
    if (!file) return;
    if (!file.type.match(/^image\//)) {
      showToast('يرجى اختيار ملف صورة صالح', 'error');
      fileInput.value = '';
      return;
    }
    var reader = new FileReader();
    reader.onload = function (evt) { showBannerImagePreview(evt.target.result); };
    reader.readAsDataURL(file);
  });

  urlInput.addEventListener('input', function () {
    if (!fileInput.files || !fileInput.files.length) {
      showBannerImagePreview(urlInput.value.trim() || null);
    }
  });
}

function showBannerImagePreview(src) {
  var box = document.getElementById('banner-image-preview');
  if (!box) return;
  if (src) {
    box.innerHTML = `<img src="${escapeHTML(src)}" alt="preview">`;
  } else {
    box.innerHTML = `<div class="banner-image-preview-empty">
      <i data-lucide="image"></i>
      <span>لا توجد صورة بعد</span>
    </div>`;
    refreshIcons();
  }
}
/* ================= THEME COLOR PICKERS ================= */

var COLOR_LABELS = {
  color_bg: 'خلفية الصفحة',
  color_surface: 'خلفية البطاقات',
  color_surface_2: 'خلفية ثانوية',
  color_border: 'الحدود',
  color_border_strong: 'حدود قوية',
  color_text: 'النص الأساسي',
  color_text_muted: 'نص ثانوي',
  color_text_faint: 'نص خفيف',
  color_brand: 'الذهبي (Brand)',
  color_brand_600: 'ذهبي غامق (نص)',
  color_brand_50: 'خلفية ذهبية فاتحة',
  color_brand_100: 'حدود ذهبية',
  color_sidebar_bg: 'خلفية القائمة',
  color_sidebar_bg_2: 'القائمة (متدرج)',
  color_sidebar_text: 'نص القائمة',
  color_grad_start: 'التدرج - البداية',
  color_grad_mid: 'التدرج - الوسط',
  color_grad_end: 'التدرج - النهاية',
};

var COLOR_GROUPS = {
  'العلامة التجارية': ['color_brand', 'color_brand_600', 'color_brand_50', 'color_brand_100'],
  'الخلفيات': ['color_bg', 'color_surface', 'color_surface_2'],
  'النصوص': ['color_text', 'color_text_muted', 'color_text_faint'],
  'الحدود': ['color_border', 'color_border_strong'],
  'الشريط الجانبي': ['color_sidebar_bg', 'color_sidebar_bg_2', 'color_sidebar_text'],
  'تدرج الأزرار': ['color_grad_start', 'color_grad_mid', 'color_grad_end'],
};

function renderColorPicker(key, value) {
  var label = COLOR_LABELS[key] || key;
  var safeVal = /^#[0-9a-fA-F]{6}$/.test(value) ? value : '#000000';
  return `
    <div class="color-picker-item" style="background:var(--surface); border:1px solid var(--border); border-radius:10px; padding:10px; display:flex; flex-direction:column; gap:8px;">
      <label style="font-size:12px; font-weight:700; color:var(--text);">${label}</label>
      <div style="display:flex; gap:8px; align-items:center;">
        <input type="color" data-color-key="${key}" value="${safeVal}" style="width:44px; height:38px; border:none; border-radius:8px; cursor:pointer; padding:2px; background:transparent;">
        <input type="text" data-color-key="${key}" class="color-hex-input" value="${escapeHTML(value)}" style="flex:1; padding:6px 10px; border:1px solid var(--border); border-radius:6px; background:var(--surface-2); font-family:monospace; font-size:12px; color:var(--text);">
      </div>
    </div>`;
}

function renderColorSection(colors) {
  var html = '';
  Object.entries(COLOR_GROUPS).forEach(([groupName, keys]) => {
    html += `<h4 style="grid-column:1/-1; font-size:12.5px; font-weight:800; margin:14px 0 4px; color:var(--brand-600);">${groupName}</h4>`;
    keys.forEach(k => { html += renderColorPicker(k, colors[k] || '#000000'); });
  });
  return html;
}

function colorKeyToCssVar(key) {
  var map = {
    color_bg: '--bg',
    color_surface: '--surface',
    color_surface_2: '--surface-2',
    color_border: '--border',
    color_border_strong: '--border-strong',
    color_text: '--text',
    color_text_muted: '--text-muted',
    color_text_faint: '--text-faint',
    color_brand: '--brand',
    color_brand_600: '--brand-600',
    color_brand_50: '--brand-50',
    color_brand_100: '--brand-100',
    color_sidebar_bg: '--sidebar-bg',
    color_sidebar_bg_2: '--sidebar-bg-2',
    color_sidebar_text: '--sidebar-text',
  };
  return map[key] || null;
}

function bindColorPickers() {
  document.querySelectorAll('#color-pickers-grid input[type="color"]').forEach(inp => {
    inp.addEventListener('input', function () {
      var key = this.dataset.colorKey;
      var val = this.value;
      var txt = document.querySelector(`.color-hex-input[data-color-key="${key}"]`);
      if (txt) txt.value = val;
      var cssVar = colorKeyToCssVar(key);
      if (cssVar) document.documentElement.style.setProperty(cssVar, val);
      if (key.startsWith('color_grad_')) updateGradientLive();
    });
  });

  document.querySelectorAll('#color-pickers-grid .color-hex-input').forEach(inp => {
    inp.addEventListener('input', function () {
      var key = this.dataset.colorKey;
      var val = this.value.trim();
      if (!/^#[0-9a-fA-F]{3,8}$/.test(val)) return;
      var col = document.querySelector(`#color-pickers-grid input[type="color"][data-color-key="${key}"]`);
      if (col) col.value = val;
      var cssVar = colorKeyToCssVar(key);
      if (cssVar) document.documentElement.style.setProperty(cssVar, val);
      if (key.startsWith('color_grad_')) updateGradientLive();
    });
  });
}

function updateGradientLive() {
  function getVal(k, def) {
    var el = document.querySelector(`.color-hex-input[data-color-key="${k}"]`);
    return el ? el.value.trim() : def;
  }
  var s = getVal('color_grad_start', '#f7e46a');
  var m = getVal('color_grad_mid', '#f1d025');
  var e = getVal('color_grad_end', '#d4b01e');
  document.documentElement.style.setProperty('--brand-grad', `linear-gradient(135deg, ${s} 0%, ${m} 55%, ${e} 100%)`);
}

function resetThemeColors() {
  if (!confirm('استرجاع جميع الألوان الافتراضية؟ سيتم فقدان التعديلات الحالية.')) return;
  fetch('api.php?action=reset_color_settings', { method: 'POST' })
    .then(r => r.json())
    .then(d => {
      if (d.success) {
        showToast(d.message);
        setTimeout(() => loadSection('settings'), 300);
      } else showToast(d.message || 'خطأ', 'error');
    });
}
