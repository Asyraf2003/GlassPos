// Run only through the disposable MariaDB and PHP server in test-cashier-journeys.sh.
const { chromium } = require('playwright-core');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { writeFileSync, renameSync, mkdirSync } = require('node:fs');
const { join } = require('node:path');

const { DB_SOCKET, DB_DATABASE, APP_URL, JOURNEY_CLOCK, JOURNEY_OUTPUT } = process.env;
assert.match(DB_DATABASE, /^glasspos_browser\d*$/);
assert.match(APP_URL, /^http:\/\/127\.0\.0\.1:\d+$/);
const sql = (query) =>
    execFileSync('mariadb', ['--no-defaults', '-uroot', '-S', DB_SOCKET, '-NB', DB_DATABASE, '-e', query], {
        encoding: 'utf8',
    }).trim();
const money = (n) => n.toLocaleString('id-ID');
const methods = ['cash', 'extra', 'transfer'];
const cases = [];
function setClock(seconds) {
    writeFileSync(JOURNEY_CLOCK + '.next', '+' + seconds + '\n');
    renameSync(JOURNEY_CLOCK + '.next', JOURNEY_CLOCK);
}
function group(letter, choices, action) {
    const variants = choices.reduce(
        (sets, values) => sets.flatMap((set) => values.map((v) => [...set, v])),
        [[]],
    );
    variants.forEach((args, i) =>
        cases.push({ id: letter + String(i + 1).padStart(2, '0'), run: (shop) => action(shop, ...args) }),
    );
}

async function journey(browser, width, scenario) {
    assert.equal(sql('SELECT COUNT(*) FROM notes'), '0', 'Requires a fresh shop');
    const base = {
        baseURL: APP_URL,
        timezoneId: 'Asia/Makassar',
        viewport: { width, height: 844 },
        reducedMotion: 'reduce',
    };
    assert.equal(width, 1280);
    const context = await browser.newContext(base);
    const p = await context.newPage();
    const admin = await browser.newPage({ ...base, viewport: { width: 1280, height: 900 } });
    const errors = [];
    const name = scenario.id + '-' + width;
    for (const page of [p, admin]) {
        page.setDefaultTimeout(8500);
        // These tests run offline. Do not let external CDNs mask local navigation failures.
        await page.route(/^https?:\/\/(?!127\.0\.0\.1:)/, (route) => route.abort());
        page.on('pageerror', (error) => errors.push(error.message));
        page.on('response', (res) => {
            if (res.status() >= 500) errors.push(res.status() + ' ' + res.url());
        });
    }
    const L = (selector) => p.locator(selector);
    const click = (selector) => L(selector).click();
    const checkMoney = async (selector, value) => {
        await L(selector).waitFor({ state: 'visible' });
        assert.equal((await L(selector).innerText()).replace(/[^\d]/g, ''), String(value), selector);
    };
    const assertVisible = async (page) => {
        assert.equal(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
            true,
            'page overflows',
        );
        assert.deepEqual(errors, []);
    };
    const login = async (page, role) => {
        await page.goto('/login');
        await page.fill('[name=email]', role + '@example.test');
        await page.fill('[name=password]', 'password123');
        await page.press('[name=password]', 'Enter');
        await page.waitForURL((url) => url.pathname != '/login');
    };
    const nextDay = async (days, draft = false) => {
        if (!days) return;
        // Restore yesterday's cart inside its 24-hour lifetime.
        const hour = Number(
            new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Makassar', hour: '2-digit' }).format(
                new Date(),
            ),
        );
        const seconds = days * 86400 - (draft ? Math.max(1, hour * 1800) : 0);
        setClock(seconds);
        for (const page of [p, admin]) await page.clock.setFixedTime(new Date(Date.now() + seconds * 1000));
    };
    const ledger = async (from, to, incoming, outgoing) => {
        await admin.goto(
            '/admin/reports/transaction-cash-ledger?period_mode=custom&date_from=' + from + '&date_to=' + to,
        );
        for (const [label, value] of [
            ['Kas Masuk', incoming],
            ['Kas Keluar', outgoing],
            ['Nilai Bersih', incoming - outgoing],
        ]) {
            const metric = admin
                .locator('.card-body')
                .filter({ has: admin.getByText(label, { exact: true }) })
                .locator('.fs-4')
                .first();
            await metric.waitFor();
            assert.equal((await metric.innerText()).replace(/[^0-9-]/g, ''), String(value), label);
        }
    };
    const stock = (product, qty) => {
        assert.match(product, /^[a-z-]+$/);
        assert.equal(
            Number(sql("SELECT qty_on_hand FROM product_inventory WHERE product_id='" + product + "'")),
            qty,
            product,
        );
    };
    const create = async (customer = name) => {
        await p.goto('/cashier/notes/workspace/create');
        await L('.cashier-note-workspace').waitFor();
        assert.equal(await L('.cashier-note-workspace').getAttribute('data-device-class'), 'desktop');
        if (!(await L('#note_customer_name').isVisible())) await click('label[for=workspace-detail-toggle]');
        await L('#note_customer_name').fill(customer);
    };
    const add = async (product) => {
        if (product === 'Servis ringan') {
            await click('[data-add-item-type=service]');
            await L('[data-service-search]:visible').last().fill(product);
            return L('[data-service-choice]:visible').last().click();
        }
        const pkg = product === 'QA package';
        await click('[data-add-item-type="' + (pkg ? 'service_store_stock' : 'product') + '"]');
        const row = L('[data-line-item]').last();
        await row
            .locator(pkg ? '[data-package-search]' : '[data-product-search]')
            .first()
            .fill(product);
        const option = row.locator('.workspace-search-result:visible').filter({ hasText: product }).first();
        await option.click();
    };
    const open = async (customer = name) => {
        await p.goto('/cashier/notes');
        await L('[data-history-note-id]')
            .filter({ hasText: customer })
            .first()
            .locator('[data-history-detail]')
            .click();
        await L('[data-payment-aggregate=net_paid]').waitFor();
    };
    const detail = async (total, paid, due, dpAllowed = false) => {
        for (const [field, value] of Object.entries({ grand_total: total, net_paid: paid, outstanding: due }))
            await checkMoney('[data-payment-aggregate=' + field + ']', value);
        assert.equal(
            await L('[data-payment-intent=pay]:visible').count(),
            dpAllowed && paid === 0 && due > 0 ? 1 : 0,
            'partial action',
        );
        assert.equal(
            await L('[data-payment-intent=settle]:visible').count(),
            due > 0 ? 1 : 0,
            'settle action',
        );
        await assertVisible(p);
    };
    const submit = async (selector) => {
        await Promise.all([
            p.waitForEvent('framenavigated', { predicate: (f) => f === p.mainFrame() }),
            click(selector),
        ]);
        await p.waitForLoadState('domcontentloaded');
        await assertVisible(p);
    };
    const pay = async (prefix, amount, method, remaining = 0) => {
        if (method === 'transfer') return submit('#' + prefix + '-payment-submit-transfer');
        const tender = method === 'extra' ? (amount === 7000 ? 10000 : 20000) : amount;
        await click('#' + prefix + '-payment-open-cash');
        await L('#inline_payment_amount_received_display:visible').fill(String(tender));
        await checkMoney('#workspace-cash-payable-text', amount);
        await checkMoney('#workspace-cash-change-text', tender - amount);
        await checkMoney('#workspace-cash-remaining-text', remaining);
        await submit('#' + prefix + '-payment-submit-cash');
    };
    const save = async (total, amount = 0, method = 'cash', prior = 0) => {
        await checkMoney('#workspace-note-total-text', total);
        await click('#workspace-open-payment-dialog');
        await L('#workspace-payment-modal.show').waitFor();
        if (prior > 0) assert.equal(await L('#workspace-payment-choice-partial:visible').count(), 0);
        const choice = !amount ? 'skip' : amount < total - prior ? 'partial' : 'full';
        await click('#workspace-payment-choice-' + choice);
        if (!amount) return submit('#workspace-payment-submit-skip');
        if (choice === 'partial') await L('#inline_payment_amount_paid_display').fill(String(amount));
        await pay('workspace', amount, method, total - prior - amount);
    };
    const settle = async (amount, method = 'cash') => {
        await click('[data-payment-intent=settle]');
        await pay('detail', amount, method);
    };
    const master = async (product, price, qty = 2) => {
        const pkg = product === 'QA package';
        await admin.goto(pkg ? '/admin/service-product-templates' : '/admin/products');
        await admin
            .locator('tbody tr')
            .filter({ hasText: product })
            .first()
            .getByText('Aksi', { exact: true })
            .click();
        await admin.click(pkg ? '#package-service-action-service-link' : '#product-action-edit-link');
        if (pkg) await admin.fill('#default_price_rupiah', String(price - qty * 28637));
        else {
            await admin.fill('#harga_jual_display[data-money-bound="1"]', String(price));
            assert.equal(await admin.inputValue('#harga_jual_display'), money(price));
            await admin.fill('#change_reason', 'Perubahan harga hari ini');
        }
        await admin.getByText(pkg ? 'Update Jasa' : 'Simpan Perubahan', { exact: true }).click();
        await admin.waitForURL((url) => !url.pathname.endsWith('/edit'));
        if (pkg) {
            await admin.goto('/admin/service-product-templates');
            await admin
                .locator('tbody tr')
                .filter({ hasText: product })
                .first()
                .getByText('Aksi', { exact: true })
                .click();
            await admin.click('#package-service-action-edit-link');
            if (qty !== 2) await admin.fill('[name="quantities[0]"]', String(qty));
            await admin
                .locator('[data-package-total]')
                .filter({ hasText: money(price) })
                .waitFor();
            await admin.getByText('Simpan Paket Service', { exact: true }).click();
            await admin
                .locator('tbody tr')
                .filter({ hasText: money(price) })
                .waitFor();
        } else {
            await admin
                .locator('tbody tr')
                .filter({ hasText: product })
                .filter({ hasText: money(price) })
                .waitFor();
            const id = product === 'QA Q' ? 'primitive-q' : product.toLowerCase();
            assert.match(id, /^[a-z-]+$/);
            assert.equal(sql("SELECT harga_jual FROM products WHERE id='" + id + "'"), String(price));
        }
        await assertVisible(admin);
    };
    const refund = async (products, value, ret = true) => {
        const before = Number(sql('SELECT COALESCE(SUM(amount_rupiah),0) FROM customer_refunds'));
        for (const label of products)
            await L('[data-refund-row="1"]').filter({ hasText: label }).first().click();
        await click('#note-refund-open-button');
        await checkMoney('#refund-modal-selected-total', value);
        assert.equal(await L('#note-refund-modal select:visible').count(), 0);
        if (ret) await L('#note-refund-form').evaluate((form) => {
            for (const row of form.querySelectorAll('[name="selected_row_ids[]"]')) {
                const input = document.createElement('input');
                input.name = 'stock_returns[' + row.value + ']';
                input.type = 'hidden';
                input.value = '1';
                form.appendChild(input);
            }
        });
        await L('#note-refund-reason').fill('Pelanggan membatalkan pembelian');
        await submit('#note-refund-submit');
        assert.equal(
            Number(sql('SELECT COALESCE(SUM(amount_rupiah),0) FROM customer_refunds')),
            before + value,
        );
    };
    const edit = async (exchange = false) => {
        await p.getByText(exchange ? 'Tukar Barang' : 'Edit Nota', { exact: true }).click();
        await L('#note_revision_reason').fill('Tukar barang sesuai permintaan pelanggan');
    };
    const reselect = async () => {
        await click('[data-package-change]:visible');
        await L('[data-package-search]:visible').fill('QA package');
        await click('[data-package-choice]:visible');
    };
    const remove = async (index) => L('[data-line-item]').nth(index).locator('[data-remove-line]').click();
    try {
        await Promise.all([login(p, 'cashier'), login(admin, 'admin')]);
        const otherCashier = async () => {
            const other = await browser.newPage(base);
            await other.route(/^https?:\/\/(?!127\.0\.0\.1:)/, (r) => r.abort());
            other.setDefaultTimeout(8500);
            other.on('pageerror', (error) => errors.push(error.message));
            await login(other, 'second');
            return other;
        };
        await scenario.run({
            p,
            admin,
            ledger,
            otherCashier,
            L,
            name,
            create,
            add,
            save,
            nextDay,
            open,
            detail,
            settle,
            master,
            refund,
            stock,
            edit,
            remove,
            reselect,
            submit,
            checkMoney,
            click,
        });
        const [first, last, incoming, outgoing] =
            sql(`SELECT MIN(paid_at), DATE_ADD(MAX(paid_at), INTERVAL 2 DAY),SUM(amount_rupiah),
        (SELECT COALESCE(SUM(amount_rupiah),0) FROM customer_refunds)+(SELECT COALESCE(SUM(amount_rupiah),0) FROM note_revision_surplus_refund_payments)
        FROM customer_payments`).split('\t');
        await ledger(first, last, Number(incoming), Number(outgoing));
        assert.deepEqual(errors, []);
        await p.screenshot({ path: join(JOURNEY_OUTPUT, name + '.png') });
        console.log('PASS', name);
    } catch (error) {
        console.error('FAIL', name, error.stack?.slice(0, 850));
        for (const [i, page] of [p, admin].entries()) {
            console.error(
                page.url(),
                (
                    await page
                        .locator('body')
                        .innerText()
                        .catch(() => '')
                ).slice(-520),
            );
            await page
                .screenshot({ path: join(JOURNEY_OUTPUT, name + '-fail-' + i + '.png') })
                .catch(() => {});
        }
        process.exitCode = 1;
    } finally {
        await Promise.all([context.close(), admin.close()]);
    }
}

group('A', [[8000, 10000, 12000], [0, 1], methods, [true, false]], async (s, price, day, method, ret) => {
    await s.create();
    await s.add('Kampas');
    await s.save(10000, 10000, method);
    await s.open();
    await s.detail(10000, 10000, 0);
    s.stock('kampas', 19);
    if (price !== 10000) await s.master('Kampas', price);
    await s.nextDay(day);
    await s.p.reload();
    await s.refund(['Kampas'], 10000, ret);
    await s.open();
    await s.p.reload();
    await s.detail(10000, 0, 0);
    await s.checkMoney('[data-payment-aggregate=refunded]', 10000);
    s.stock('kampas', 19);
    assert.equal(sql('SELECT note_state FROM notes'), 'refunded');
});
group('B', [[9000, 12000, 15000], [0, 1, 2], methods, methods], async (s, price, day, first, last) => {
    await s.create();
    await s.add('Lampu');
    await s.add('Servis ringan');
    await s.save(19000, 12000, first);
    await s.open();
    await s.detail(19000, 12000, 7000);
    if (price !== 12000) await s.master('Lampu', price);
    await s.nextDay(day);
    await s.open();
    await s.detail(19000, 12000, 7000);
    await s.settle(7000, last);
    await s.p.reload();
    await s.detail(19000, 19000, 0);
    s.stock('lampu', 19);
    assert.equal(
        sql(
            'SELECT COUNT(*), SUM(amount_rupiah), DATEDIFF(MAX(paid_at), MIN(paid_at)) FROM customer_payments',
        ),
        '2\t19000\t' + day,
    );
});
group(
    'C',
    [
        [0, 6000, 12000],
        [4000, 6000, 9000, 12000, 15000],
        [0, 1],
    ],
    async (s, paid, b, day) => {
        const item = { 4000: 'Ring', 6000: 'Mur', 9000: 'Baut', 12000: 'Seal', 15000: 'Karet' }[b];
        await s.create();
        await s.add(paid === 6000 ? 'Servis ringan' : 'Lampu');
        await s.save(paid === 6000 ? 7000 : 12000, paid);
        await s.nextDay(day);
        await s.open();
        await s.edit(paid === 12000);
        await s.add(item);
        await s.remove(0);
        const due = Math.max(0, b - paid);
        const inline = paid === 12000 ? due : 0;
        await s.save(b, inline, 'cash', paid);
        await s.p.reload();
        await s.detail(b, Math.min(b, paid + inline), due - inline);
        if (due > inline) {
            await s.settle(due);
            await s.p.reload();
            await s.detail(b, b, 0);
        }
        if (b < paid) {
            await s.checkMoney('[data-payment-aggregate=revision_refunded]', paid - b);
            assert.equal(
                sql(
                    'SELECT SUM(amount_rupiah),DATEDIFF(MAX(effective_date),MAX(occurred_at)) FROM note_revision_surplus_refund_payments',
                ),
                String(paid - b) + '\t0',
            );
        }
        s.stock('lampu', 20);
        s.stock(item.toLowerCase(), 19);
    },
);
group(
    'D',
    [
        [90000, 100000, 120000],
        [107274, 110000, 125000],
        [1, 3],
        [false, true],
    ],
    async (s, price, dp, n, separate) => {
        await s.create();
        await s.add('QA package');
        await s.add('Kampas');
        await s.save(110000);
        await s.open();
        await s.edit();
        await s.remove(1);
        await s.add('Kabel');
        await s.add('Rantai');
        await s.save(150000, dp);
        await s.p.reload();
        await s.detail(150000, dp, 150000 - dp);
        s.stock('kampas', 20);
        await s.nextDay(1);
        if (price !== 100000) await s.master('QA package', price);
        await s.open();
        await s.detail(150000, dp, 150000 - dp);
        if (separate) {
            await s.settle(150000 - dp);
            await s.p.reload();
            await s.refund(['Kabel', 'Rantai'], 50000);
            await s.create(s.name + '-new');
        } else {
            await s.edit();
            await s.remove(2);
            await s.remove(1);
        }
        for (let i = 0; i < n; i++) await s.add('QA package');
        const total = price * n + (separate ? 0 : 100000);
        await s.save(total, total - (separate ? 0 : dp), 'cash', separate ? 0 : dp);
        if (separate) await s.open(s.name + '-new');
        await s.p.reload();
        await s.detail(total, total, 0);
        s.stock('kabel', separate ? 19 : 20);
        s.stock('rantai', separate ? 19 : 20);
        s.stock('primitive-q', 23 - 2 * (1 + n));
        assert.equal(
            Number(sql('SELECT SUM(amount_rupiah) FROM customer_payments')),
            price * n + (separate ? 150000 : 100000),
        );
    },
);
group(
    'E',
    [
        [90000, 100000, 120000],
        [1, 3],
    ],
    async (s, price, n) => {
        await s.create();
        await s.add('QA package');
        await s.checkMoney('#workspace-note-total-text', 100000);
        await s.p.waitForResponse(
            (r) => r.url().includes('draft') && r.request().method() !== 'GET' && r.ok(),
        );
        await s.nextDay(1, true);
        if (price !== 100000) await s.master('QA package', price);
        await s.p.reload();
        await s.L('[data-package-change]:visible').waitFor();
        assert.equal(sql('SELECT COUNT(*) FROM notes'), '0');
        s.stock('primitive-q', 23);
        if (price !== 100000) await s.reselect();
        for (let i = 0; i < n; i++) await s.add('QA package');
        const total = price * (1 + n);
        await s.save(total, total);
        await s.open();
        await s.detail(total, total, 0);
        assert.equal(
            sql('SELECT DATEDIFF(paid_at, recorded_at) FROM customer_payments'),
            '0',
            'checkout date',
        );
        s.stock('primitive-q', 23 - 2 * (1 + n));
    },
);
group(
    'F',
    [
        [9000, 12000, 15000],
        [false, true],
    ],
    async (s, price, increment) => {
        await lamp(s);
        await s.nextDay(1);
        if (price !== 12000) await s.master('Lampu', price);
        await s.open();
        await s.edit();
        if (increment) await s.click('[data-qty-increment]:visible');
        else await s.add('Lampu');
        const total = price + 19000;
        await s.save(total, 0, 'cash', 12000);
        await s.p.reload();
        await s.detail(total, 12000, total - 12000);
        s.stock('lampu', 18);
        assert.equal(
            sql(
                "SELECT GROUP_CONCAT(line_total_rupiah ORDER BY line_total_rupiah) FROM work_item_store_stock_lines l JOIN work_items w ON w.id=l.work_item_id WHERE w.status <> 'canceled'",
            ),
            [12000, price].sort((a, b) => a - b).join(','),
        );
    },
);
async function lamp(s, paid = 12000, withService = arguments.length === 1) {
    await s.create();
    await s.add('Lampu');
    if (withService) await s.add('Servis ringan');
    const total = withService ? 19000 : 12000;
    await s.save(total, paid);
    await s.open();
    await s.detail(total, paid, total - paid);
}
function edge(id, run) {
    cases.push({ id, run });
}
edge('G01', async (s) => {
    await lamp(s);
    await s.p.reload();
    await s.detail(19000, 12000, 7000);
    await s.edit();
    await s.add('Ring');
    await s.save(23000, 0, 'cash', 12000);
    await s.p.reload();
    await s.detail(23000, 12000, 11000);
    assert.equal(sql('SELECT COUNT(*) FROM customer_payments'), '1');
});
edge('G02', async (s) => {
    await s.create();
    await s.add('Lampu');
    await s.add('Servis ringan');
    await s.click('#workspace-open-payment-dialog');
    await s.click('#workspace-payment-choice-partial');
    await s.L('#inline_payment_amount_paid_display').fill('12000');
    await s.L('#workspace-payment-submit-transfer').dblclick();
    await s.p.waitForURL((u) => !u.pathname.endsWith('/create'));
    await s.open();
    await s.detail(19000, 12000, 7000);
    s.stock('lampu', 19);
    assert.equal(sql('SELECT COUNT(*) FROM customer_payments'), '1');
});
edge('G03', async (s) => {
    await lamp(s, 12000);
    await s.refund(['Lampu'], 12000);
    await s.open();
    await s.detail(12000, 0, 0);
    await s.p.getByText('Buat Nota Baru', { exact: true }).click();
    await s.L('#note_customer_name').fill('Berikutnya');
    await s.add('Mur');
    await s.save(6000, 6000);
    await s.open('Berikutnya');
    await s.detail(6000, 6000, 0);
    assert.equal(sql('SELECT COUNT(*) FROM notes'), '2');
    s.stock('lampu', 19);
});
edge('G04', async (s) => {
    await s.create();
    await s.add('Kampas');
    await s.add('Lampu');
    await s.save(22000, 22000);
    await s.open();
    await s.refund(['Kampas'], 10000);
    await s.open();
    await s.detail(22000, 12000, 0);
    await s.checkMoney('[data-payment-aggregate=current_total]', 12000);
    await s.refund(['Lampu'], 12000);
    await s.open();
    await s.detail(22000, 0, 0);
    s.stock('kampas', 19);
    s.stock('lampu', 19);
});
edge('G05', async (s) => {
    await lamp(s);
    await s.edit();
    await s.remove(1);
    await s.add('Ring');
    await s.remove(0);
    await s.save(4000, 0, 'cash', 12000);
    await s.p.reload();
    await s.detail(4000, 4000, 0);
    await s.checkMoney('[data-payment-aggregate=revision_refunded]', 8000);
    assert.equal(sql('SELECT COUNT(*) FROM customer_refunds'), '0');
});
edge('G06', async (s) => {
    await lamp(s, 12000);
    await s.refund(['Lampu'], 12000);
    await s.open();
    await s.detail(12000, 0, 0);
    assert.equal(await s.L('[data-refund-row="1"]:visible').count(), 0);
    assert.equal(sql('SELECT COUNT(*) FROM customer_refunds'), '1');
    s.stock('lampu', 19);
});
edge('G08', async (s) => {
    await lamp(s);
    await s.nextDay(2);
    await s.open();
    assert.equal(await s.p.getByText('Edit Nota', { exact: true }).count(), 0);
    await s.settle(7000);
    await s.p.reload();
    await s.detail(19000, 19000, 0);
});
edge('G09', async (s) => {
    await lamp(s);
    await s.nextDay(1);
    await s.open();
    await s.edit();
    await s.add('Ring');
    await s.nextDay(2);
    await s.save(23000, 0, 'cash', 12000);
    await s.p.getByText('Akses Ditolak', { exact: true }).waitFor();
    await s.open();
    await s.detail(19000, 12000, 7000);
    s.stock('ring', 20);
});
edge('G10', async (s) => {
    await lamp(s);
    const url = s.p.url();
    await s.edit();
    await s.add('Ring');
    const tab = await s.otherCashier();
    await tab.goto(url);
    await tab.click('[data-payment-intent=settle]');
    await tab.click('#detail-payment-submit-transfer');
    await tab
        .locator('[data-payment-aggregate=outstanding]')
        .filter({ hasText: /^0$/ })
        .waitFor({ timeout: 5000 });
    await tab.close();
    await s.save(23000, 0, 'cash', 12000);
    await s.L('[data-workspace-error]:visible').first().waitFor();
    assert.equal(await s.p.getByText('Produk belum dipilih', { exact: true }).count(), 0);
    await s.open();
    await s.detail(19000, 19000, 0);
    s.stock('ring', 20);
});
edge('G12', async (s) => {
    await s.create();
    await s.add('QA package');
    await s.click('#workspace-open-payment-dialog');
    await s.click('#workspace-payment-choice-full');
    await s.master('QA package', 120000);
    await s.submit('#workspace-payment-submit-transfer');
    assert.equal(sql('SELECT COUNT(*) FROM notes'), '0');
    s.stock('primitive-q', 23);
    await s.p
        .getByText(/Harga paket berubah/)
        .first()
        .waitFor();
    await s.reselect();
    await s.save(120000, 120000);
    await s.open();
    await s.detail(120000, 120000, 0);
});
edge('G13', async (s) => {
    await s.create();
    await s.add('QA package');
    await s.add('Kabel');
    await s.add('Rantai');
    await s.save(150000, 125000);
    await s.nextDay(1);
    await s.master('QA package', 120000);
    await s.open();
    await s.edit();
    await s.remove(2);
    await s.remove(1);
    await s.save(100000, 0, 'cash', 125000);
    await s.p.reload();
    await s.detail(100000, 100000, 0);
    await s.checkMoney('[data-payment-aggregate=revision_refunded]', 25000);
    await s.create('Baru');
    for (let i = 0; i < 3; i++) await s.add('QA package');
    await s.save(360000, 360000);
    await s.open('Baru');
    await s.detail(360000, 360000, 0);
    assert.equal(
        sql(
            'select sum(amount_rupiah)-(select sum(amount_rupiah) from note_revision_surplus_refund_payments) from customer_payments',
        ),
        '460000',
    );
    s.stock('primitive-q', 15);
});

edge('G07', async (s) => {
    await lamp(s, 12000);
    await s.nextDay(1);
    await s.open();
    await s.edit();
    await s.click('[data-add-item-type=service]');
    await s.L('[data-service-search]:visible').fill('Servis ringan');
    await s.click('[data-service-choice]:visible');
    await s.remove(0);
    await s.save(7000, 0, 'cash', 12000);
    await s.p.reload();
    await s.detail(7000, 7000, 0);
    await s.checkMoney('[data-payment-aggregate=revision_refunded]', 5000);
    assert.equal(
        sql(
            'SELECT amount_rupiah, DATEDIFF(effective_date,(SELECT MIN(paid_at) FROM customer_payments)) FROM note_revision_surplus_refund_payments',
        ),
        '5000\t1',
    );
    const day = sql('SELECT DATE(MIN(paid_at)) FROM customer_payments');
    const tomorrow = sql('SELECT DATE_ADD(DATE(MIN(paid_at)),INTERVAL 1 DAY) FROM customer_payments');
    await s.ledger(day, day, 12000, 0);
    await s.ledger(tomorrow, tomorrow, 0, 5000);
    s.stock('lampu', 20);
});
edge('G11', async (s) => {
    await s.create('Awal');
    await s.add('QA Q');
    await s.L('[data-qty-input]:visible').fill('17');
    await s.save(17 * 28637, 17 * 28637);
    s.stock('primitive-q', 6);
    await lamp(s);
    await s.edit();
    await s.remove(1);
    await s.remove(0);
    for (let i = 0; i < 3; i++) await s.add('QA package');
    const other = await s.otherCashier();
    await other.goto('/cashier/notes/workspace/create');
    if (!(await other.isVisible('#note_customer_name')))
        await other.click('label[for=workspace-detail-toggle]');
    await other.fill('#note_customer_name', 'Toko');
    await other.click('[data-add-item-type=product]');
    await other.fill('[data-product-search]:visible', 'QA Q');
    await other.locator('.workspace-search-result:visible').filter({ hasText: 'QA Q' }).first().click();
    await other.click('#workspace-open-payment-dialog');
    await other.click('#workspace-payment-choice-full');
    await other.click('#workspace-payment-submit-transfer');
    await other.waitForURL((u) => !u.pathname.endsWith('/create'));
    await other.close();
    s.stock('primitive-q', 5);
    await s.save(300000, 288000, 'transfer', 12000);
    await s.L('[data-workspace-error]').waitFor();
    assert.match(await s.L('[data-workspace-error]').innerText(), /stok|stock/i);
    await s.open();
    await s.detail(19000, 12000, 7000);
    s.stock('lampu', 19);
    s.stock('primitive-q', 5);
    assert.equal(sql('SELECT COUNT(*) FROM customer_payments'), '3');
});
edge('G14', async (s) => {
    await s.create();
    await s.add('QA package');
    await s.save(100000, 60000);
    await s.nextDay(1);
    await s.master('QA package', 120000, 3);
    await s.open();
    await s.edit();
    for (let i = 0; i < 3; i++) await s.add('QA package');
    await s.save(460000, 400000, 'cash', 60000);
    await s.p.reload();
    await s.detail(460000, 460000, 0);
    s.stock('primitive-q', 12);
    assert.equal(
        sql(
            "select group_concat(qty order by qty) from work_item_store_stock_lines l join work_items w on w.id=l.work_item_id where w.status<>'canceled'",
        ),
        '2,3,3,3',
    );
});
edge('G15', async (s) => {
    await s.master('QA Q', 28000);
    await s.create();
    await s.add('QA package');
    await s.p.getByText(/Harga komponen berubah/).waitFor();
    await s.checkMoney('[data-package-total]', 98726);
    await s.save(98726, 98726);
    await s.open();
    await s.detail(98726, 98726, 0);
    s.stock('primitive-q', 21);
});

// Both roles create and filter notes in one shared shop.
edge('H01', async ({ p, admin, stock }) => {
    const visit = async (page, role) => {
        await page.goto('/' + role + '/notes');
        const add = page.getByRole('link', { name: 'Tambah Nota', exact: true });
        await add.waitFor();
        assert.equal(await add.locator('i,svg').count(), 0);
        assert.deepEqual(await page.locator('[data-history-bucket]').allTextContents(), ['Lunas', 'Belum Lunas']);
        return add;
    };
    const sale = async (page, role, name, paid) => {
        await (await visit(page, role)).click();
        await page.waitForURL('**/' + role + '/notes/workspace/create');
        await page.fill('#note_customer_name', name);
        await page.click('[data-add-item-type=product]');
        await page.fill('[data-product-search]:visible', 'Lampu');
        await page.locator('.workspace-search-result:visible').filter({ hasText: 'Lampu' }).first().click();
        if (!paid) {
            await page.click('[data-add-item-type=service]');
            await page.fill('[data-service-search]:visible', 'Servis ringan');
            await page.click('[data-service-choice]:visible');
        }
        await page.click('#workspace-open-payment-dialog');
        await page.click('#workspace-payment-choice-' + (paid ? 'full' : 'partial'));
        if (!paid) await page.fill('#inline_payment_amount_paid_display', '12000');
        await page.click('#workspace-payment-submit-transfer');
        await page.waitForURL((url) => url.pathname === '/' + role + '/notes');
        await page.getByText(name, { exact: true }).first().waitFor();
    };

    await sale(p, 'cashier', 'Rani DP', false);
    await sale(admin, 'admin', 'Rani Lunas', true);
    stock('lampu', 18);
    for (const [page, role] of [[p, 'cashier'], [admin, 'admin']]) {
        await visit(page, role);
        const names = page.locator(role === 'admin'
            ? '#admin-note-table-body tr td:nth-child(2)'
            : '[data-history-note-id] .cashier-note-card-primary strong');
        const expectList = async (expected) => {
            await names.first().filter({ hasText: expected[0] }).waitFor();
            assert.deepEqual(await names.allInnerTexts(), expected);
        };
        const choose = async (key, active) => {
            const button = page.locator('[data-history-bucket="' + key + '"]');
            await Promise.all([
                page.waitForResponse((r) => r.url().includes('/notes/table') && r.ok()),
                button.click(),
            ]);
            await page.waitForURL((url) => url.searchParams.get('bucket') === (active ? key : 'all'));
            assert.equal(await button.getAttribute('aria-pressed'), String(active));
        };
        await expectList(['Rani Lunas', 'Rani DP']);
        await choose('unfinished', true);
        await expectList(['Rani DP']);
        await page.reload();
        await expectList(['Rani DP']);
        await choose('completed', true);
        await expectList(['Rani Lunas']);
        await choose('completed', false);
        await expectList(['Rani Lunas', 'Rani DP']);
        await page.screenshot({ path: join(JOURNEY_OUTPUT, 'history-' + role + '.png') });
        const search = page.locator('#' + role + '-note-search-input');
        await search.fill('Rani DP');
        await expectList(['Rani DP']);
        await choose('completed', true);
        await names.first().waitFor({ state: 'detached' });
        await choose('unfinished', true);
        await expectList(['Rani DP']);
    }
});

edge('H02', async (s) => {
    await s.create();
    await s.add('Lampu');
    await s.add('Kampas');
    await s.add('Servis ringan');
    await s.save(29000, 22000);
    await s.master('Lampu', 18000);
    await s.open();
    await s.edit();
    await s.remove(0);
    await s.add('Karet');
    await s.save(32000, 0, 'cash', 22000);
    await s.detail(32000, 22000, 10000);
    await s.edit();
    await s.L('#note_revision_reason').fill('Tambah lampu baru');
    await s.add('Lampu');
    await s.save(50000, 28000, 'cash', 22000);
    await s.p.reload();
    await s.detail(50000, 50000, 0);
    const history = s.L('[data-note-desktop-panel="history-main"]');
    await history.locator('summary').first().click();
    const versions = history.locator('.note-detail-version-row');
    assert.deepEqual(await versions.locator('.note-detail-version-name').allTextContents(), ['v3', 'v2', 'v1']);
    const initial = history.locator('#nota-v1');
    await initial.locator('summary').press('Enter');
    assert.match(await initial.innerText(), /Lampu × 1[\s\S]*Rp 12\.000/);
    assert.equal(await initial.locator('.version-sign').first().innerText(), '');
    const checkSwap = async (page) => {
        const version = page.locator('#nota-v2[open]');
        await version.locator('.note-detail-version-lines').waitFor();
        assert.match(await version.innerText(), /Perubahan dari v1/);
        for (const [key, text] of [
            ['removed', /−[\s\S]*Lampu × 1[\s\S]*Rp 12\.000/],
            ['added', /\+[\s\S]*Karet × 1[\s\S]*Rp 15\.000/],
            ['same', /Kampas × 1[\s\S]*Rp 10\.000/],
        ]) assert.match((await version.locator('[data-change=' + key + ']').allInnerTexts()).join(' '), text);
        assert.equal(await version.evaluate((el) => el.scrollWidth <= el.clientWidth + 1), true);
    };
    await history.locator('#nota-v2 summary').click();
    await checkSwap(s.p);
    const latest = history.locator('#nota-v3');
    await latest.locator('summary').click();
    assert.match(await latest.innerText(), /Perubahan dari v2/);
    assert.match(await latest.locator('[data-change=added]').innerText(), /Lampu × 1[\s\S]*Rp 18\.000/);
    assert.equal(await latest.locator('[data-change=removed]').count(), 0);
    await history.locator('.note-detail-version-list').screenshot({ path: join(JOURNEY_OUTPUT, 'versions.png') });

    assert.ok((await history.innerText()).includes('Sistem menutup nota setelah pembayaran lunas.'));
    assert.equal(process.env.APP_ENV, 'testing');
    execFileSync('php', ['artisan', 'audit:outbox:process']);
    const page = s.admin;
    const audit = async () => {
        await Promise.all([page.waitForResponse((r) => r.url().includes('/audit-logs/table')), page.goto('/admin/audit-logs')]);
        await page.waitForURL((u) => u.searchParams.has('page'));
    };
    const link = page.getByRole('link', { name: 'Nota v2', exact: true }).first();
    await audit();
    assert.equal(await page.getByRole('link', { name: 'Nota v2', exact: true }).count(), 2);
    await page.screenshot({ path: join(JOURNEY_OUTPUT, 'audit-links.png') });
    await link.click();
    await checkSwap(page);
    assert.equal(new URL(page.url()).hash, '#nota-v2');
    await page.reload();
    await checkSwap(page);
    await page.screenshot({ path: join(JOURNEY_OUTPUT, 'audit-version.png') });
    await audit();
    await page.getByRole('row').filter({ has: page.getByText('Nota v2', { exact: true }) }).last().getByText('Detail').click();
    await link.click();
    await checkSwap(page);
    await audit();
    const paid = page.getByRole('row').filter({ hasText: 'payment allocated' });
    for (const version of [1, 3]) {
        const payment = paid.filter({ hasText: 'Nota v' + version });
        assert.match(await payment.innerText(), /kasir/);
        await payment.getByRole('link', { name: 'Nota v' + version }).click();
        await page.locator('#nota-v' + version + '[open] .note-detail-version-lines').waitFor();
        assert.equal(new URL(page.url()).hash, '#nota-v' + version);
        await audit();
    }
    assert.equal(sql('SELECT COUNT(*) FROM note_revisions'), '3');
    s.stock('lampu', 19);
    s.stock('kampas', 19);
    s.stock('karet', 19);
});

require('./test-service-deposits.cjs')(edge, sql);
require('./test-transaction-reports.cjs')(edge,sql);
(async () => {
    mkdirSync(JOURNEY_OUTPUT, { recursive: true });
    const browser = await chromium.launch({
        executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium',
    });
    try {
        const selected = process.argv.slice(2);
        const jobs =
            selected[0] === 'smoke'
                ? ['A06', 'B06', 'C30', 'D35', 'F06', 'G03']
                : selected.length
                  ? selected
                  : cases.map((c) => c.id);
        for (const arg of jobs) {
            const [id, width = '1280'] = arg.split('-');
            const scenario = cases.find((c) => c.id === id);
            assert.ok(scenario, id);
            setClock(0);
            if (process.env.JOURNEY_RESET) execFileSync(process.env.JOURNEY_RESET);
            await journey(browser, Number(width), scenario);
        }
    } finally {
        await browser.close();
    }
})().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
