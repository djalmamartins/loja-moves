/* Google Analytics, Google Ads, Tag Manager e pixels da Meta, do TikTok e do Pinterest. Nada é pedido a esses serviços antes de a pessoa aceitar. */
(() => {
    const setup = JSON.parse(document.getElementById("medicao").textContent);
    const KEY = "loja:medicao", SENT = "loja:compras";
    const banner = document.querySelector(".consent");
    const read = (key) => { try { return localStorage.getItem(key); } catch { return null; } };
    const write = (key, value) => { try { localStorage.setItem(key, value); } catch { /* sem armazenamento, o aviso volta na próxima página */ } };

    /* O endereço enviado não leva a chave de pedidos e contas, só a origem da campanha. */
    const campaign = new URLSearchParams([...new URLSearchParams(location.search)].filter(([name]) => /^(utm_\w+|gclid|gbraid|wbraid|fbclid|ttclid|epik)$/.test(name))).toString();
    const address = location.origin + setup.path + (campaign ? `?${campaign}` : "");
    const from = document.referrer && !document.referrer.startsWith(location.origin) ? document.referrer : "";
    // Páginas com dados da pessoa não recebem os programas da Meta, do Pinterest nem o Tag Manager.
    const guarded = setup.private || setup.secret;

    const load = (src, page = window) => {
        const script = page.document.createElement("script");
        script.async = true;
        script.src = src;
        page.document.head.append(script);
    };
    const image = (address, values) => {
        const pixel = new Image();
        pixel.referrerPolicy = "no-referrer";
        pixel.src = `${address}?${new URLSearchParams(values)}`;
    };
    const cookie = (name) => document.cookie.split("; ").find((part) => part.startsWith(`${name}=`))?.slice(name.length + 1) || "";
    const codes = (data) => data.items.map((item) => item.item_id);
    const pieces = (data) => data.items.reduce((sum, item) => sum + item.quantity, 0);

    const allow = { ad_storage: "granted", analytics_storage: "granted", ad_user_data: "granted", ad_personalization: "denied" };

    /* Analytics e Google Ads usam o mesmo programa. Junto do Tag Manager, a fila deles fica separada, para o contêiner não contar de novo. */
    const google = {
        start() {
            const queue = setup.gtm && !guarded ? "lojaGoogle" : "dataLayer";
            window[queue] = window[queue] || [];
            window.gtag = function () { window[queue].push(arguments); };
            gtag("consent", "default", allow);
            gtag("js", new Date());
            gtag("set", { page_location: address, page_referrer: from });
            [setup.ga4, setup.ads].filter(Boolean).forEach((id) => gtag("config", id, { page_location: address, page_referrer: from }));
            load(`https://www.googletagmanager.com/gtag/js?id=${setup.ga4 || setup.ads}${queue === "dataLayer" ? "" : `&l=${queue}`}`);
        },
        track({ name, data }) {
            if (setup.ga4) gtag("event", name, { ...data, send_to: setup.ga4 });
            if (setup.ads && setup.ads_label && name === "purchase") {
                gtag("event", "conversion", { send_to: `${setup.ads}/${setup.ads_label}`, value: data.value, currency: data.currency, transaction_id: data.transaction_id });
            }
        },
    };

    /* O contêiner recebe os eventos no padrão de comércio do Google. Um contêiner pode ler a página inteira: por isso não entra no fechamento, na conta nem no pedido. */
    const manager = {
        start() {
            window.dataLayer = window.dataLayer || [];
            (function () { window.dataLayer.push(arguments); })("consent", "default", allow);
            window.dataLayer.push({ "gtm.start": Date.now(), event: "gtm.js" });
            load(`https://www.googletagmanager.com/gtm.js?id=${setup.gtm}`);
        },
        track({ name, data }) {
            window.dataLayer.push({ ecommerce: null });
            window.dataLayer.push({ event: name, ecommerce: data });
        },
    };

    const META = { view_item: "ViewContent", add_to_cart: "AddToCart", begin_checkout: "InitiateCheckout", purchase: "Purchase" };
    const meta = {
        start() {
            if (guarded) return;
            const fbq = window.fbq = function () { fbq.callMethod ? fbq.callMethod(...arguments) : fbq.queue.push(arguments); };
            Object.assign(fbq, { push: fbq, loaded: true, version: "2.0", queue: [] });
            window._fbq = window._fbq || fbq;
            load("https://connect.facebook.net/en_US/fbevents.js");
            fbq("set", "autoConfig", false, setup.pixel);
            fbq("init", setup.pixel);
            fbq("track", "PageView");
        },
        track({ name, data }) {
            const values = { value: data.value, currency: data.currency, content_type: "product", content_ids: codes(data) };
            if (!guarded) return fbq("track", META[name], values);
            const query = { id: setup.pixel, ev: META[name], dl: address, rl: "", if: "false", ts: Date.now(), "cd[value]": values.value, "cd[currency]": values.currency, "cd[content_type]": "product", "cd[content_ids]": JSON.stringify(values.content_ids) };
            if (data.transaction_id) query.eid = data.transaction_id;
            ["_fbp", "_fbc"].forEach((key) => { if (cookie(key)) query[key.slice(1)] = cookie(key); });
            image("https://www.facebook.com/tr", query);
        },
    };

    const PINTEREST = { view_item: "pagevisit", add_to_cart: "addtocart", begin_checkout: "initiatecheckout", purchase: "checkout" };
    const pinterest = {
        start() {
            if (guarded) return;
            const pintrk = window.pintrk = function () { pintrk.queue.push([...arguments]); };
            Object.assign(pintrk, { queue: [], version: "3.0" });
            load("https://s.pinimg.com/ct/core.js");
            pintrk("load", setup.pinterest);
            pintrk("page");
        },
        track({ name, data }) {
            const values = { value: data.value, currency: data.currency, order_quantity: pieces(data) };
            if (data.transaction_id) values.order_id = values.event_id = data.transaction_id;
            if (!guarded) return pintrk("track", PINTEREST[name], { ...values, line_items: data.items.map((item) => ({ product_id: item.item_id, product_name: item.item_name, product_price: item.price, product_quantity: item.quantity })) });
            image("https://ct.pinterest.com/v3/", { tid: setup.pinterest, event: PINTEREST[name], ...Object.fromEntries(Object.entries(values).map(([key, value]) => [`ed[${key}]`, value])), noscript: 1 });
        },
    };

    /* O TikTok não aceita o aviso por imagem. Nas páginas com dados da pessoa, ele roda numa página vazia da loja, sem o endereço do pedido e sem os campos. */
    const TIKTOK = { view_item: "ViewContent", add_to_cart: "AddToCart", begin_checkout: "InitiateCheckout", purchase: "Purchase" };
    const tiktok = {
        start() { if (!guarded) this.open(); },
        open() {
            if (this.page) return this.page;
            this.page = !guarded ? Promise.resolve(window) : new Promise((resolve) => {
                const frame = document.createElement("iframe");
                Object.assign(frame, { hidden: true, title: "Medição", referrerPolicy: "no-referrer", src: `${document.body.dataset.base}/medicao${campaign ? `?${campaign}` : ""}` });
                frame.addEventListener("load", () => resolve(frame.contentWindow), { once: true });
                document.body.append(frame);
            });
            return this.page = this.page.then((page) => {
                const src = "https://analytics.tiktok.com/i18n/pixel/events.js", id = setup.tiktok;
                const ttq = page.ttq = page.ttq || [];
                page.TiktokAnalyticsObject = "ttq";
                ttq.methods = ["page", "track", "identify", "instances", "debug", "on", "off", "once", "ready", "alias", "group", "enableCookie", "disableCookie", "holdConsent", "revokeConsent", "grantConsent"];
                ttq.setAndDefer = (target, method) => { target[method] = (...values) => { target.push([method, ...values]); }; };
                ttq.methods.forEach((method) => ttq.setAndDefer(ttq, method));
                ttq.instance = (name) => { const one = ttq._i[name] || []; ttq.methods.forEach((method) => ttq.setAndDefer(one, method)); return one; };
                ttq._i = { [id]: Object.assign([], { _u: src }) };
                ttq._t = { [id]: Date.now() };
                ttq._o = { [id]: {} };
                load(`${src}?sdkid=${id}&lib=ttq`, page);
                if (!guarded) ttq.page();
                return page;
            });
        },
        track({ name, data }) {
            const values = { value: data.value, currency: data.currency, content_type: "product", content_ids: codes(data), contents: data.items.map((item) => ({ content_id: item.item_id, content_name: item.item_name, price: item.price, quantity: item.quantity })) };
            this.open().then((page) => page.ttq.track(TIKTOK[name], values, ...(data.transaction_id ? [{ event_id: data.transaction_id }] : [])));
        },
    };

    const services = [
        (setup.ga4 || setup.ads) && google, setup.gtm && !guarded && manager,
        setup.pixel && meta, setup.pinterest && pinterest, setup.tiktok && tiktok,
    ].filter(Boolean);
    // Um serviço bloqueado ou com defeito não impede os outros.
    const each = (work) => services.forEach((service) => { try { work(service); } catch (error) { console.warn("Medição:", error); } });

    const track = (event) => {
        if (event.name === "purchase") {
            const sent = (read(SENT) || "").split(",");
            if (sent.includes(event.data.transaction_id)) return;
            write(SENT, [event.data.transaction_id, ...sent].slice(0, 30).join(","));
        }
        each((service) => service.track(event));
    };

    let started = false;
    const start = () => {
        // Nas páginas com chave no endereço, os serviços só entram quando há uma compra a registrar.
        if (started || (setup.secret && !setup.events.length)) return;
        started = true;
        each((service) => service.start());
        setup.events.forEach(track);
    };
    document.addEventListener("loja:evento", ({ detail }) => { if (started) track(detail); });

    document.querySelectorAll("[data-consent]").forEach((button) => button.addEventListener("click", () => {
        const choice = button.dataset.consent;
        write(KEY, choice);
        banner.hidden = true;
        if (choice === "sim") return start();
        document.cookie.split("; ").map((part) => part.split("=")[0]).filter((name) => /^(_ga|_gid|_gcl|_fb|_tt|ttcsid|_pin|_epik|_derived_epik)/.test(name)).forEach((name) => {
            const host = location.hostname.split(".");
            document.cookie = `${name}=; max-age=0; path=/`;
            host.forEach((_, i) => { document.cookie = `${name}=; max-age=0; path=/; domain=.${host.slice(i).join(".")}`; });
        });
        // Quem retira o aceite sai da página já sem os programas carregados.
        if (started) location.reload();
    }));
    document.querySelector("[data-consent-open]")?.addEventListener("click", () => { banner.hidden = false; banner.querySelector("button").focus(); });

    const choice = read(KEY);
    if (choice === "sim") start();
    else if (choice !== "nao") banner.hidden = false;
})();
