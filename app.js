(function () {
  const root = document.documentElement;
  const themeBtns = document.querySelectorAll('[data-theme-choice]');
  const savedTheme = localStorage.getItem('ems_pages_theme') || 'graphite';

  function applyTheme(theme) {
    root.setAttribute('data-theme', theme);
    localStorage.setItem('ems_pages_theme', theme);
    themeBtns.forEach((b) => {
      b.classList.toggle('active', b.getAttribute('data-theme-choice') === theme);
    });
  }

  themeBtns.forEach((btn) => {
    btn.addEventListener('click', () => applyTheme(btn.getAttribute('data-theme-choice')));
  });
  applyTheme(savedTheme);

  const previews = {
    graphite: {
      src: 'assets/preview/dashboard_graphite.png',
      alt: 'EMS Dashboard in Graphite theme',
      caption: 'Graphite (Default Dark) -- Operational Dashboard with live status filters, custom Blender outline iconography, and JetBrainsMono Nerd Font.'
    },
    paper: {
      src: 'assets/preview/calendar_paper.png',
      alt: 'EMS Calendar in Paper theme',
      caption: 'Paper (High-Contrast Light) -- Monthly scheduling grid with zero horizontal overflow and hairline borders.'
    },
    nordic: {
      src: 'assets/preview/admin_nordic.png',
      alt: 'EMS Admin Console in Nordic theme',
      caption: 'Nordic (Cool Slate) -- Administrative control plane for approvals, user moderation, and portable SQL backups.'
    }
  };

  const previewImg = document.getElementById('preview-img');
  const previewCaption = document.getElementById('preview-caption');
  const previewBtns = document.querySelectorAll('[data-preview]');
  previewBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      const key = btn.getAttribute('data-preview');
      const item = previews[key];
      if (!item) return;
      previewImg.src = item.src;
      previewImg.alt = item.alt;
      previewCaption.textContent = item.caption;
      previewBtns.forEach((b) => b.classList.toggle('active', b === btn));
    });
  });

  const bookings = [
    { id: 101, title: 'Systems Architecture Review', facility: 'Main Auditorium', date: '2026-12-20', start: '09:00', end: '11:00', status: 'approved' },
    { id: 102, title: 'Database Migration Workshop', facility: 'Engineering Hall B', date: '2026-12-20', start: '10:00', end: '12:00', status: 'ongoing' },
    { id: 103, title: 'Security Audit Briefing', facility: 'Innovation Lab 204', date: '2026-12-20', start: '13:30', end: '15:00', status: 'approved' },
    { id: 104, title: 'Campus Open Forum', facility: 'Outdoor Courtyard', date: '2026-12-21', start: '14:00', end: '16:30', status: 'pending' }
  ];

  let activeFilter = 'all';
  const tbody = document.getElementById('sim-tbody');
  const statusEl = document.getElementById('sim-status');
  const form = document.getElementById('sim-form');
  const filterBtns = document.querySelectorAll('[data-filter]');

  function renderTable() {
    const filtered = activeFilter === 'all' ? bookings : bookings.filter((b) => b.status === activeFilter);
    tbody.innerHTML = filtered.map((b) => `
      <tr>
        <td>#${b.id}</td>
        <td>${b.title.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))}</td>
        <td>${b.facility}</td>
        <td>${b.date} ${b.start}-${b.end}</td>
        <td><span class="badge badge-${b.status}">${b.status}</span></td>
      </tr>
    `).join('');
  }

  filterBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      activeFilter = btn.getAttribute('data-filter');
      filterBtns.forEach((b) => b.classList.toggle('active', b === btn));
      renderTable();
    });
  });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const title = document.getElementById('sim-title').value.trim();
    const facility = document.getElementById('sim-facility').value;
    const date = document.getElementById('sim-date').value;
    const start = document.getElementById('sim-start').value;
    const end = document.getElementById('sim-end').value;

    if (!title || !date || !start || !end) {
      statusEl.className = 'status-banner err';
      statusEl.textContent = 'Validation error: all booking fields are required.';
      return;
    }
    if (start >= end) {
      statusEl.className = 'status-banner err';
      statusEl.textContent = 'Validation error: end time must be strictly after start time.';
      return;
    }

    const clash = bookings.find(
      (b) => b.facility === facility && b.date === date && start < b.end && end > b.start
    );
    if (clash) {
      statusEl.className = 'status-banner err';
      statusEl.textContent = `Conflict rejected: "${clash.title}" already holds ${facility} on ${date} (${clash.start}-${clash.end}).`;
      return;
    }

    const nextId = bookings.length ? Math.max(...bookings.map((b) => b.id)) + 1 : 101;
    bookings.unshift({ id: nextId, title, facility, date, start, end, status: 'pending' });
    statusEl.className = 'status-banner ok';
    statusEl.textContent = `Booking #${nextId} queued as PENDING for ${facility} on ${date} (${start}-${end}).`;
    renderTable();
  });

  renderTable();
})();
