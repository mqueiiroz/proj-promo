"use strict";

function registrarMetrica(evento) {
    fetch("/api/metricas", {
        method: "POST",
        body: new URLSearchParams({ evento }),
        credentials: "omit",
        keepalive: true,
    }).catch(() => {});
}

window.addEventListener("pageshow", () => registrarMetrica("visita"));

function registrarCliqueNaLoja(evento) {
    if (evento.target instanceof Element && evento.target.closest("a[data-metrica-loja]")) {
        registrarMetrica("clique_loja");
    }
}

document.addEventListener("click", registrarCliqueNaLoja);
document.addEventListener("auxclick", evento => {
    if (evento.button === 1) registrarCliqueNaLoja(evento);
});
