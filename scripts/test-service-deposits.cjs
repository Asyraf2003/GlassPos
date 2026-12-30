const assert = require('node:assert/strict');

module.exports = (edge, sql) => {
    edge('P08', async s => {
        await s.create();
        await s.add('QA package');
        await s.add('Lampu');
        await s.save(112000, 69274);
        await s.open();
        await s.refund(['QA package'], 0, false);
        await s.open();
        await s.detail(112000, 69274, 0);
        await s.edit(true);
        await s.add('Karet');
        await s.remove(0);
        await s.save(15000, 3000, 'cash', 12000);
        await s.p.reload();
        await s.detail(15000, 15000, 0);
        s.stock('primitive-q', 21);
        const day = sql('SELECT transaction_date FROM notes');
        await s.admin.goto('/admin/reports/service-package-profit-breakdown?period_mode=custom&date_from=' + day + '&date_to=' + day);
        assert.match(await s.admin.locator('body').innerText(), /Laba Kotor Paket untuk Toko[\s\S]{0,100}Rp 34\.268/);
        assert.equal(sql('SELECT COUNT(*) FROM note_revision_surplus_refund_payments'), '0');
    });
    for (const [id, amount, settle, product, retained] of [
        ['P01', 70000, false, 'QA package', 57274],
        ['P02', 57274, false, 'QA package', 57274],
        ['P03', 70000, true, 'QA package', 57274],
        ['P04', 5000, false, 'Servis ringan', 0],
        ['P05', 5000, true, 'Servis ringan', 0],
    ]) edge(id, async s => {
        const total = retained ? 100000 : 7000;
        await s.create();
        await s.add(product);
        await s.save(total, amount);
        await s.open();
        await s.detail(total, amount, total - amount);
        if (settle) {
            await s.nextDay(1);
            await s.open();
            await s.settle(total - amount);
            await s.p.reload();
            await s.detail(total, total, 0);
        }
        const cashOut = (settle ? total : amount) - retained;
        await s.refund([product], cashOut, false);
        await s.open();
        await s.p.reload();
        await s.detail(total, retained, 0);
        await s.checkMoney('[data-payment-aggregate=refunded]', cashOut);
        assert.equal(sql('SELECT note_state FROM notes'), 'refunded');
        assert.equal(await s.L('[data-refund-row="1"]').count(), 0);
        assert.equal(await s.p.getByText('Edit Nota', {exact: true}).count(), 0);
        if (retained) s.stock('primitive-q', 21);
        const dates = '?period_mode=custom&date_from=' + sql('SELECT transaction_date FROM notes')
            + '&date_to=' + sql('SELECT MAX(paid_at) FROM customer_payments');
        await s.admin.goto('/admin/reports/transactions' + dates);
        assert.match(await s.admin.locator('body').innerText(), /Sisa Tagihan Pelanggan\s+Rp 0/);
        if (retained) {
            await s.admin.goto('/admin/reports/service-package-profit-breakdown' + dates);
            const text = await s.admin.locator('body').innerText();
            assert.match(text, /Bagian Mekanik\s+Rp 0/);
            assert.match(text, /Laba Kotor Paket untuk Toko[\s\S]{0,100}Rp 34\.268/);
        }
    });
    edge('P06', async s => {
        await s.create();
        await s.add('Lampu');
        await s.click('#workspace-open-payment-dialog');
        assert.equal(await s.L('#workspace-payment-choice-partial:visible').count(), 0);
        await s.click('#workspace-payment-choice-skip');
        await s.submit('#workspace-payment-submit-skip');
        await s.open();
        await s.detail(12000, 0, 12000);
        await s.settle(12000);
        await s.p.reload();
        await s.detail(12000, 12000, 0);
    });
    edge('P07', async s => {
        await s.create();
        await s.add('QA package');
        await s.add('Lampu');
        await s.click('#workspace-open-payment-dialog');
        await s.click('#workspace-payment-choice-partial');
        await s.checkMoney('#dp-minimum', 69274);
        const input = s.L('#inline_payment_amount_paid_display');
        await input.fill('69273');
        for (const id of ['submit-transfer','open-cash'])
            assert.equal(await s.L('#workspace-payment-' + id).isDisabled(), true);
        await input.fill('69274');
        await s.submit('#workspace-payment-submit-transfer');
        await s.open();
        await s.detail(112000, 69274, 42726);
    });
};
