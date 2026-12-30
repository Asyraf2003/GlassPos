const assert = require('node:assert/strict');

module.exports = (edge,sql) => {
    const date = () => sql('SELECT MIN(transaction_date) FROM notes');
    async function report(s, name, end = date()) {
        const url = name === 'operational-profit'
            ? '?period_mode=daily&reference_date='+end
            : '?period_mode=custom&date_from='+date()+'&date_to='+end;
        await s.admin.goto('/admin/reports/'+name+url);
        assert.equal(new URL(s.admin.url()).pathname, '/admin/reports/'+name);
        return s.admin.locator('body').innerText();
    }
    const metric = (text, label, n) => {
        const match = text.split(label+'\n')[1]?.match(/^(?:Rp )?(-?[\d.]+)/);
        assert.equal(match?.[1].replaceAll('.',''), String(n),label);
    };
    edge('R01',async s=>{
        await s.create(); await s.add('Kampas'); await s.add('Lampu'); await s.save(22000,22000);
        await s.nextDay(1); await s.open(); await s.refund(['Kampas'],10000,false);
        await s.open(); await s.detail(22000,12000,0);
        const end=sql('SELECT MAX(refunded_at) FROM customer_refunds');
        metric(await report(s,'transactions',end),'Sisa Tagihan Pelanggan',0);
        await s.admin.goto('/admin/dashboard');
        metric(await s.admin.locator('body').innerText(),'Sisa Tagihan',0);
        s.stock('kampas',19);
        assert.doesNotMatch(await s.p.locator('body').innerText(),/Stok toko kembali: 1/);
    });
    edge('R02',async s=>{
        await s.create(); await s.add('QA package'); await s.save(100000,100000);
        await s.open(); await s.refund(['QA package'],100000,false); await s.open();
        s.stock('primitive-q',21);
        const text=await report(s,'service-package-profit-breakdown');
        assert.match(text,/Laba Kotor Paket untuk Toko[\s\S]{0,100}Rp -23\.006/);
        assert.match(text,/Bagian Mekanik\s+Rp 0/);
    });
    edge('R03',async s=>{
        await s.create(); await s.add('Lampu'); await s.save(12000,12000);
        const prior=async()=> {
            metric(await report(s,'operational-profit'),'Modal Barang Stok',2000);
            assert.match(await report(s,'inventory-stock-value'),/LAMPU\s+Lampu\s+19\s/);
        };
        await prior();await s.nextDay(1); await s.open(); await s.edit(true);
        await s.click('[data-add-item-type=service]');
        await s.L('[data-service-search]:visible').fill('Servis ringan');
        await s.click('[data-service-choice]:visible'); await s.remove(0);
        await s.save(7000,0,'cash',12000);await s.p.reload();await s.detail(7000,7000,0);
        await prior();s.stock('lampu',20);
    });
    edge('R04',async s=>{
        await s.create();await s.add('Kampas');await s.add('Lampu');await s.save(22000,22000);
        await s.open();await s.refund(['Lampu'],12000,false);await s.open();await s.edit(true);
        await s.add('Mur');await s.remove(0);await s.save(6000,0,'cash',10000);
        await s.p.reload();await s.detail(6000,6000,0);
        const text=await report(s,'transactions');
        assert.doesNotMatch(text,/Pengembalian Dana Penuh/);
        metric(text,'Sisa Tagihan Pelanggan',0);
        await s.refund(['Mur'],6000,false); await s.open();
        metric(await report(s,'transactions'),'Sisa Tagihan Pelanggan',0);
        assert.equal(await s.p.getByText('Edit Nota',{exact:true}).count(),0);
    });
};
