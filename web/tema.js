"use strict";

(() => {
    const chaveTema = "radar-hardware-tema";
    const raiz = document.documentElement;

    function lerTema() {
        try {
            return localStorage.getItem(chaveTema) === "claro" ? "claro" : "escuro";
        } catch {
            return "escuro";
        }
    }

    raiz.dataset.tema = lerTema();
    document.addEventListener("DOMContentLoaded", () => {
        const botao = document.getElementById("alternar-tema");
        function aplicarTema(tema) {
            raiz.dataset.tema = tema;
            botao.setAttribute("aria-pressed", String(tema === "claro"));
            document.dispatchEvent(new Event("tema-alterado"));
        }

        aplicarTema(raiz.dataset.tema);
        botao.hidden = false;
        botao.addEventListener("click", () => {
            const tema = raiz.dataset.tema === "claro" ? "escuro" : "claro";
            aplicarTema(tema);
            try {
                localStorage.setItem(chaveTema, tema);
            } catch {
                // A troca ainda vale para a página atual.
            }
        });
        window.addEventListener("storage", evento => {
            if (evento.key === chaveTema || evento.key === null) aplicarTema(lerTema());
        });
    });
})();
