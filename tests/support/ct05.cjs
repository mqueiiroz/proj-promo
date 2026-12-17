const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const dados = JSON.parse(fs.readFileSync(0, 'utf8'));
const cliques = [];
function elemento(tag) {
    return {
        tag, children: [], dataset: {}, value: '',
        setAttribute() {}, addEventListener(nome, fn) { this[nome] = fn; },
        append(...filhos) { this.children.push(...filhos); },
        replaceChildren(...filhos) { this.children = filhos; },
        add(opcao) { this.children.push(opcao); }
    };
}
const cupons = elemento('div');
const loja = elemento('select');
const validade = elemento('select');
let copiado;
const contexto = {
    document: {createElement: elemento, getElementById: id => ({cupons, 'cupom-loja': loja, 'cupom-validade': validade})[id]},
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
    validade.value = '1';
    validade.change();
    assert.equal(cupons.children[0].tag, 'p');
    validade.value = '';
    validade.change();
    const card = cupons.children[1].children[0];
    const [copiar, abrir] = card.children.find(el => el.className === 'acoes-cupom').children;
    await copiar.click();
    assert.equal(copiado, 'CT05');
    abrir.click();
    process.stdout.write(JSON.stringify(cliques));
});
