/* Google Analytics 4 e pixel da Meta. Nada é pedido a esses serviços antes de a pessoa aceitar. */
(() => {
    const setup = JSON.parse(document.getElementById("medicao").textContent);
    const KEY = "loja:medicao", SENT = "loja:compras";
    const banner = document.querySelector(".consent");
    const read = (key) => { try { return localStorage.getItem(key); } catch { return null; } };
    const write = (key, value) => { try { localStorage.setItem(key, value); } catch { /* sem armazenamento, o aviso volta na próxima página */ } };

    /* O endereço enviado não leva a chave de pedidos e contas, só a origem da campanha. */
    const campaign = new URLSearchParams([...new URLSearchParams(location.search)].filter(([name]) => /^(utm_\w+|gclid|fbclid)$/.test(name))).toString();
    const address = location.origin + setup.path + (campaign ? `?${campaign}` : "");
    const from = document.referrer && !document.referrer.startsWith(location.origin) ? document.referrer : "";
    // Páginas com dados da pessoa não recebem o programa da Meta: só o aviso do evento, montado aqui.
    const guarded = setup.private || setup.secret;

    const load = (src) => {
        const script = document.createElement("script");
        script.async = true;
        script.src = src;
        document.head.append(script);
    };
    const google = () => {
        window.dataLayer = window.dataLayer || [];
        window.gtag = function () { window.dataLayer.push(arguments); };
        gtag("consent", "default", { ad_storage: "granted", analytics_storage: "granted", ad_user_data: "granted", ad_personalization: "denied" });
        gtag("js", new Date());
        gtag("set", { page_location: address, page_referrer: from });
        gtag("config", setup.ga4, { page_location: address, page_referrer: from });
        load(`https://www.googletagmanager.com/gtag/js?id=${setup.ga4}`);
    };
    const meta = () => {
        const fbq = window.fbq = function () { fbq.callMethod ? fbq.callMethod(...arguments) : fbq.queue.push(arguments); };
        Object.assign(fbq, { push: fbq, loaded: true, version: "2.0", queue: [] });
        window._fbq = window._fbq || fbq;
        load("https://connect.facebook.net/en_US/fbevents.js");
        fbq("set", "autoConfig", false, setup.pixel);
        fbq("init", setup.pixel);
        fbq("track", "PageView");
    };

    const META = { view_item: "ViewContent", add_to_cart: "AddToCart", begin_checkout: "InitiateCheckout", purchase: "Purchase" };
    const cookie = (name) => document.cookie.split("; ").find((part) => part.startsWith(`${name}=`))?.slice(name.length + 1) || "";
    const metaEvent = ({ name, data }) => {
        const values = { value: data.value, currency: data.currency, content_type: "product", content_ids: data.items.map((item) => item.item_id) };
        if (!guarded) return fbq("track", META[name], values);
        const query = new URLSearchParams({ id: setup.pixel, ev: META[name], dl: address, rl: "", if: "false", ts: Date.now(), "cd[value]": values.value, "cd[currency]": values.currency, "cd[content_type]": "product", "cd[content_ids]": JSON.stringify(values.content_ids) });
        if (data.transaction_id) query.set("eid", data.transaction_id);
        ["_fbp", "_fbc"].forEach((key) => { if (cookie(key)) query.set(key.slice(1), cookie(key)); });
        const pixel = new Image();
        pixel.referrerPolicy = "no-referrer";
        pixel.src = `https://www.facebook.com/tr?${query}`;
    };
    const track = (event) => {
        if (event.name === "purchase") {
            const sent = (read(SENT) || "").split(",");
            if (sent.includes(event.data.transaction_id)) return;
            write(SENT, [event.data.transaction_id, ...sent].slice(0, 30).join(","));
        }
        if (setup.ga4) gtag("event", event.name, event.data);
        if (setup.pixel) metaEvent(event);
    };

    let started = false;
    const start = () => {
        // Nas páginas com chave no endereço, o Google só entra quando há uma compra a registrar.
        if (started || (setup.secret && !setup.events.length)) return;
        started = true;
        if (setup.ga4) google();
        if (setup.pixel && !guarded) meta();
        setup.events.forEach(track);
    };
    document.addEventListener("loja:evento", ({ detail }) => { if (started) track(detail); });

    document.querySelectorAll("[data-consent]").forEach((button) => button.addEventListener("click", () => {
        const choice = button.dataset.consent;
        write(KEY, choice);
        banner.hidden = true;
        if (choice === "sim") return start();
        document.cookie.split("; ").map((part) => part.split("=")[0]).filter((name) => /^(_ga|_gid|_fb)/.test(name)).forEach((name) => {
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
