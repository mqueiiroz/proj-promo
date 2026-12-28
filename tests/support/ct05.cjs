const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const dados = JSON.parse(fs.readFileSync(0, 'utf8'));
const cliques = [];
function elemento(tag) {
    return {
        tag, children: [], dataset: {}, value: '',
        setAttribute() {}, addEventListener(nome, fn) { this[nome] = fn; },
        contains(el) { return el === this || this.children.some(f => f.contains?.(el)); },
        append(...filhos) { for (const f of filhos) f.parent = this; this.children.push(...filhos); },
        remove() {
            if (this.contains(contexto.document.activeElement)) contexto.document.activeElement = null;
            this.parent.children.splice(this.parent.children.indexOf(this), 1);
        },
        focus() { contexto.document.activeElement = this; },
        querySelector(tag) {
            for (const f of this.children) {
                const resultado = f.tag === tag ? f : f.querySelector?.(tag);
                if (resultado) return resultado;
            }
        },
        replaceChildren(...filhos) { this.children = []; this.append(...filhos); },
        add(opcao) { this.children.push(opcao); }
    };
}
const cupons = elemento('div');
const loja = elemento('select');
const validade = elemento('select');
const categoria = elemento('select');
let copiado;
const contexto = {
    document: {createElement: elemento, getElementById: id => ({cupons, 'cupom-loja': loja, 'cupom-validade': validade, 'cupom-categoria': categoria})[id]},
    window: elemento('window'), Option: class {}, URLSearchParams, AbortSignal, setTimeout() {}, clearTimeout,
    navigator: {clipboard: {async writeText(valor) { copiado = valor; }}},
    async fetch(url, opcoes) {
        assert.equal(url, '/api/cupons');
        if (opcoes.method === 'POST') cliques.push(Object.fromEntries(opcoes.body));
        return {ok: true, json: async () => dados};
    }
};
vm.runInNewContext(fs.readFileSync(process.argv[2], 'utf8'), contexto);
setImmediate(async () => {
    assert.equal(cupons.children[0].textContent, 'Kabum');
    categoria.value = 'GPU';
    categoria.change();
    assert.equal(cupons.children[0].tag, 'p');
    categoria.value = 'SSD';
    categoria.change();
    assert.equal(cupons.children[0].tag, 'h2');
    validade.value = '1';
    validade.change();
    assert.equal(cupons.children[0].tag, 'p');
    validade.value = '';
    validade.change();
    const card = cupons.children[1].children[0];
    const [copiar, abrir] = card.children.find(el => el.className === 'acoes-cupom').children;
    copiar.focus();
    validade.change();
    assert.equal(contexto.document.activeElement, copiar);
    assert.equal(cupons.children[1].children[0], card);
    await copiar.click();
    assert.equal(copiado, 'CT05');
    abrir.click();
    const consultar = contexto.fetch;
    contexto.fetch = async () => ({ok: false});
    contexto.window.pageshow({persisted:true});
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(loja.disabled, true);
    categoria.change();
    const tentar = cupons.children[1];
    assert.equal(tentar.textContent, 'Tentar novamente');
    contexto.fetch = consultar;
    await tentar.click();
    assert.equal(loja.disabled, false);
    assert.equal(cupons.children[0].tag, 'h2');
    process.stdout.write(JSON.stringify(cliques));
});
