// Abre cada tela numa moldura, muda a largura e anota quando o conteúdo passa dela.
// A barra vertical ocupa 15 px, como no Mac e no Windows com a barra sempre visível: é nela que largura de 100vw vaza.
const send = async (url, selector, fields) => {
    const page = new DOMParser().parseFromString(await (await fetch(url)).text(), 'text/html');
    const form = page.querySelector(selector).closest('form');
    const body = new FormData(form);
    Object.entries(fields).forEach(([name, value]) => body.set(name, value));
    const reply = await fetch(form.getAttribute('action'), { method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    return `${url} respondeu ${reply.status}: ${(await reply.text()).slice(0, 300)}`;
};
const offenders = (view, width) => [...view.document.querySelectorAll('body *')].filter((el) => {
    const box = el.getBoundingClientRect();
    if (!box.width || Math.max(box.right, view.getComputedStyle(el).overflowX === 'visible' ? box.left + el.scrollWidth : 0) <= width + 1) return false;
    for (let up = el.parentElement; up && up !== view.document.body; up = up.parentElement) if (view.getComputedStyle(up).overflowX !== 'visible') return false;
    return true;
}).slice(-3).map((el) => el.tagName.toLowerCase() + (el.getAttribute('class') ? '.' + el.getAttribute('class').trim().replace(/\s+/g, '.') : ''));
const wait = (ms) => new Promise((done) => setTimeout(done, ms));
const measure = async (url, result) => {
    const frame = document.createElement('iframe');
    frame.style.cssText = 'position:absolute;top:0;left:0;height:850px;border:0;width:' + PLAN.widths[0] + 'px';
    await new Promise((done) => { frame.onload = done; frame.src = url; document.body.append(frame); });
    const view = frame.contentWindow;
    const root = view.document.documentElement;
    const status = view.performance.getEntriesByType('navigation')[0]?.responseStatus;
    if (status !== 200 || view.location.pathname !== new URL(url, location).pathname) result.lost.push(`${url} respondeu ${status} em ${view.location.pathname}`);
    const style = view.document.createElement('style');
    style.textContent = '::-webkit-scrollbar{width:15px;height:15px}';
    view.document.head.append(style);
    for (const width of PLAN.widths) {
        frame.style.width = width + 'px';
        await wait(60);
        result.screens++;
        result.bar = Math.max(result.bar, view.innerWidth - root.clientWidth);
        const extra = root.scrollWidth - root.clientWidth;
        const menu = [...view.document.querySelectorAll('nav.menu>a,nav.menu>.menu__item')].filter((el) => el.offsetWidth).map((el) => el.getBoundingClientRect());
        if (width > 900 && new Set(menu.map((box) => Math.round(box.top + box.height / 2))).size > 1) result.broken.push(`${url} em ${width} px`);
        if (width > 900 && !menu.length && view.document.querySelector('nav.menu') && !view.document.querySelector('.menu-button')?.offsetWidth) result.broken.push(`${url} em ${width} px ficou sem menu`);
        if (extra > 0) result.wide.push(`${url} em ${width} px passa ${extra} px: ${offenders(view, root.clientWidth).join(', ')}`);
    }
    frame.remove();
};
addEventListener('load', async () => {
    const sent = [];
    const result = { screens: 0, bar: 0, wide: [], broken: [], lost: [] };
    try {
        for (const step of PLAN.before) sent.push(await send(...step));
        const queue = [...PLAN.pages];
        await Promise.all([1, 2, 3, 4].map(async () => { while (queue.length) await measure(queue.shift(), result); }));
    } catch (error) {
        result.lost.push(String(error));
    }
    if (result.lost.length) result.lost.push(...sent);
    await fetch('/largura/resultado', { method: 'POST', body: JSON.stringify(result) });
});
