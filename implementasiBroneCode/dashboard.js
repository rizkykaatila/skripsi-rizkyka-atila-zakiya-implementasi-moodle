(() => {
    const labels = {visible: 'Semua yang ditampilkan', star: 'Favorit', hidden: 'Disembunyikan'};
    const pageSize = 8;

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    function init(root) {
        const config = JSON.parse(root.dataset.broneDashboard);
        const output = root.querySelector('[data-groups]');
        const filter = root.querySelector('[data-filter]');
        const mode = root.querySelector('[data-mode]');
        const search = root.querySelector('[data-search]');
        const dialog = root.querySelector('[data-dialog]');
        const message = root.querySelector('[data-message]');
        const notice = root.querySelector('[data-notice]');
        const dismiss = root.querySelector('[data-dismiss]');
        const clear = root.querySelector('[data-clear]');
        const pages = new Map();
        const open = new Set();
        const accents = new Map(config.groups.flatMap(group =>
            group.courses.map((course, index) => [course.id, index % 6])
        ));
        let pending = null;
        let saving = false;

        function icon(name, fallback) {
            const image = element('img');
            image.alt = '';
            image.src = config.icons + name + '.svg';
            image.addEventListener('error', () => image.replaceWith(element('span', '', fallback)), {once: true});
            return image;
        }

        function button(label, handler) {
            const control = element('button', '', label);
            control.type = 'button';
            control.addEventListener('click', handler);
            return control;
        }

        function announce(text, isError = false) {
            notice.classList.toggle('brone-notice-error', isError);
            dismiss.hidden = !text;
            message.textContent = text;
        }

        dismiss.addEventListener('click', () => {
            announce('');
            filter.focus({preventScroll: true});
        });

        async function save(course, action, value, trigger) {
            if (saving) {
                return;
            }
            saving = true;
            trigger.disabled = true;
            announce('');
            try {
                const response = await fetch(config.endpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: new URLSearchParams({
                        sesskey: config.sesskey,
                        id: String(course.id),
                        action,
                        value: value ? '1' : '0',
                    }),
                });
                if (!response.ok || !(await response.json()).saved) {
                    throw new Error('Save failed');
                }
                course[action] = value;
                render();
                const replacement = output.querySelector('[data-action="' + action + '"][data-course="' + course.id + '"]');
                (replacement || filter).focus({preventScroll: true});
                const status = action === 'star'
                    ? (value ? ' ditambahkan ke Favorit.' : ' dikeluarkan dari Favorit.')
                    : (value ? ' disembunyikan.' : ' sudah dikembalikan ke daftar utama.');
                announce(course.name + status);
            } catch {
                trigger.disabled = false;
                announce('Perubahan gagal disimpan. Muat ulang halaman lalu coba lagi.', true);
            } finally {
                saving = false;
            }
        }

        dialog.addEventListener('close', () => {
            if (dialog.returnValue === 'hide' && pending) {
                save(pending.course, 'hidden', true, pending.trigger);
            }
            pending = null;
        });

        function actions(course) {
            const controls = element('div', 'brone-actions');
            const star = button('', () => save(course, 'star', !course.star, star));
            const visibility = button('', () => {
                if (course.hidden) {
                    save(course, 'hidden', false, visibility);
                } else {
                    pending = {course, trigger: visibility};
                    dialog.returnValue = 'cancel';
                    root.querySelector('[data-dialog-text]').textContent =
                        course.name + ' akan disembunyikan dari daftar utama. Kamu tetap terdaftar di kelas ini.';
                    dialog.showModal();
                }
            });
            const starLabel = course.star ? 'Hapus dari Favorit' : 'Tambahkan ke Favorit';
            const visibilityLabel = course.hidden ? 'Tampilkan kembali' : 'Sembunyikan';
            for (const [control, name, label] of [[star, 'star', starLabel], [visibility, 'hidden', visibilityLabel]]) {
                control.dataset.course = course.id;
                control.dataset.action = name;
                control.title = label;
                control.setAttribute('aria-label', label + ' ' + course.name);
            }
            star.setAttribute('aria-pressed', String(course.star));
            star.append(icon(course.star ? 'star-active' : 'star', course.star ? '★' : '☆'));
            visibility.append(icon(course.hidden ? 'eye-open' : 'eye-off', course.hidden ? 'Tampilkan' : 'Sembunyikan'));
            controls.append(star, visibility);
            return controls;
        }

        function courseCard(course, period) {
            const card = element('article', 'brone-card');
            card.dataset.accent = String(accents.get(course.id));
            const info = element('div', 'brone-info');
            const title = element('a', 'brone-course-name', course.name);
            title.href = course.url;
            info.append(title, element('span', 'brone-period', period));
            if (course.sks && mode.value !== 'summary') {
                info.append(element('span', 'brone-sks', course.sks + ' SKS'));
            }
            card.append(info, actions(course));

            if (mode.value === 'summary') {
                const fields = element('dl', 'brone-metadata');
                const addField = (label, value) => {
                    const row = element('div');
                    row.append(element('dt', '', label), element('dd', '', value || '—'));
                    fields.append(row);
                };
                addField('Fakultas', course.faculty);
                addField('Program Studi', course.program);
                addField('Jenjang', course.degree);
                addField('SKS', course.sks);
                addField('Kode', course.code);
                card.append(fields);
            }

            const progress = element('div', 'brone-progress');
            if (course.progress === null) {
                progress.textContent = 'Progres tidak tersedia';
            } else {
                const caption = element('div', 'brone-progress-caption');
                caption.append(element('span', '', 'Aktivitas tercatat selesai'),
                    element('strong', '', course.progress + '%'));
                const bar = element('progress');
                bar.max = 100;
                bar.value = course.progress;
                bar.setAttribute('aria-label', 'Aktivitas tercatat selesai');
                progress.append(caption, bar);
            }
            card.append(progress);
            return card;
        }

        function render() {
            const query = search.value.trim().toLocaleLowerCase('id');
            clear.disabled = search.value.length === 0;
            const matches = config.groups.map(group => ({
                period: group.period,
                courses: group.courses.filter(course => {
                    const visible = filter.value === 'hidden' ? course.hidden
                        : !course.hidden && (filter.value !== 'star' || course.star);
                    return visible && course.name.toLocaleLowerCase('id').includes(query);
                }),
            })).filter(group => group.courses.length);
            const total = matches.reduce((sum, group) => sum + group.courses.length, 0);
            root.querySelector('[data-count]').textContent = total + ' mata kuliah · Semua periode · ' + labels[filter.value];
            output.replaceChildren();
            if (!matches.length) {
                const empty = query ? 'Tidak ada mata kuliah yang cocok dengan pencarian.'
                    : {visible: 'Belum ada mata kuliah yang ditampilkan.', star: 'Belum ada mata kuliah favorit.',
                        hidden: 'Belum ada mata kuliah yang disembunyikan.'}[filter.value];
                output.append(element('p', 'brone-empty', empty));
                return;
            }
            if (!open.size && !root.dataset.initialized) {
                open.add(matches[0].period);
            }
            root.dataset.initialized = 'true';
            for (const group of matches) {
                const section = element('details', 'brone-group');
                section.open = Boolean(query) || open.has(group.period);
                section.addEventListener('toggle', () => {
                    if (search.value.trim()) {
                        return;
                    }
                    if (section.open) {
                        open.add(group.period);
                    } else {
                        open.delete(group.period);
                    }
                });
                section.append(element('summary', '', group.period + ' · ' + group.courses.length + ' mata kuliah'));
                const body = element('div', 'brone-group-body');
                const grid = element('div', 'brone-grid brone-' + mode.value);
                const lastPage = Math.ceil(group.courses.length / pageSize);
                const page = Math.min(pages.get(group.period) || 1, lastPage);
                pages.set(group.period, page);
                const start = (page - 1) * pageSize;
                group.courses.slice(start, start + pageSize).forEach(course => {
                    grid.append(courseCard(course, group.period));
                });
                body.append(grid);
                const footer = element('div', 'brone-pagination');
                const end = Math.min(start + pageSize, group.courses.length);
                const range = start + 1 === end ? String(end) : (start + 1) + '-' + end;
                footer.append(element('span', '', 'Menampilkan ' + range + ' dari ' + group.courses.length + ' mata kuliah'));
                if (lastPage > 1) {
                    const nav = element('nav');
                    nav.setAttribute('aria-label', 'Halaman ' + group.period);
                    const go = (number) => {
                        pages.set(group.period, number);
                        open.add(group.period);
                        render();
                        output.querySelectorAll('nav')[Array.from(output.querySelectorAll('nav')).findIndex(
                            node => node.getAttribute('aria-label') === 'Halaman ' + group.period
                        )]?.querySelector('[aria-current="page"]')?.focus({preventScroll: true});
                    };
                    const previous = button('Sebelumnya', () => go(page - 1));
                    previous.disabled = page === 1;
                    nav.append(previous);
                    for (let number = 1; number <= lastPage; number++) {
                        const step = button(String(number), () => go(number));
                        if (number === page) {
                            step.setAttribute('aria-current', 'page');
                        }
                        nav.append(step);
                    }
                    const next = button('Berikutnya', () => go(page + 1));
                    next.disabled = page === lastPage;
                    nav.append(next);
                    footer.append(nav);
                }
                body.append(footer);
                section.append(body);
                output.append(section);
            }
        }

        const resetResults = () => {
            pages.clear();
            root.removeAttribute('data-initialized');
            render();
        };
        filter.addEventListener('change', () => {
            open.clear();
            announce('');
            resetResults();
        });
        mode.addEventListener('change', render);
        search.addEventListener('input', resetResults);
        clear.addEventListener('click', () => {
            search.value = '';
            resetResults();
            search.focus();
        });
        render();
    }

    function styleDashboard(root) {
        const page = document.querySelector('body#page-my-index');
        const navbar = page?.querySelector('#page-wrapper > nav.navbar');
        const brand = navbar?.querySelector('.navbar-brand');
        const userNavigation = navbar?.querySelector('#usernavigation');
        const heading = page?.querySelector('#page-header [data-region="header-actions-container"]');
        const footer = page?.querySelector('#page-footer');
        if (!brand || !userNavigation || !heading || !footer) {
            return;
        }

        const base = new URL(JSON.parse(root.dataset.broneDashboard).endpoint);
        const dashboard = new URL('../../my/', base);
        brand.textContent = 'BRONE UB';
        brand.href = dashboard.href;
        const primary = navbar.querySelector('.primary-navigation');
        for (const link of primary?.querySelectorAll('a[href]') || []) {
            const path = new URL(link.href).pathname.replace(/(?:\/index\.php|\/)$/, '');
            if (path === dashboard.pathname.replace(/\/$/, '')) {
                link.closest('li')?.classList.add('brone-duplicate-dashboard');
            }
        }

        const links = element('div', 'brone-site-links');
        const faculty = element('a', '', 'Fakultas');
        faculty.href = new URL('../../course/index.php', base).href;
        const guide = element('a', '', 'Panduan');
        guide.href = 'https://docs.moodle.org/503/en/Dashboard';
        guide.target = '_blank';
        guide.rel = 'noopener noreferrer';
        const active = element('a', 'brone-current-page', 'Dashboard');
        active.href = dashboard.href;
        active.setAttribute('aria-current', 'page');
        links.append(faculty, guide, active);
        userNavigation.before(links);

        const edit = userNavigation.querySelector('.editmode-switch-form');
        if (edit) {
            heading.append(edit);
        }
        footer.prepend(element('div', 'brone-footer-label', 'BRONE UB'));
        page.classList.add('brone-dashboard-page');
    }

    const start = () => {
        const roots = document.querySelectorAll('[data-brone-dashboard]');
        if (roots.length) {
            styleDashboard(roots[0]);
            roots.forEach(init);
        }
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, {once: true});
    } else {
        start();
    }
})();
