# Testes de navegador

Na raiz do checkout, instale Playwright em diretório temporário e execute o teste com Edge já instalado no Windows.

```powershell
npm.cmd install --prefix "$env:TEMP/radar-pw-rh25" --ignore-scripts playwright@1.56.1
$env:NODE_PATH="$env:TEMP/radar-pw-rh25/node_modules"
$env:PW_CHANNEL="msedge"
node --test tests/browser/cupons.test.cjs tests/browser/catalogo.test.cjs
```

Em Linux, use Chromium com o Playwright.

```sh
deps=$(mktemp -d)
npm install --prefix "$deps" --ignore-scripts playwright@1.56.1
"$deps/node_modules/.bin/playwright" install --with-deps chromium
NODE_PATH="$deps/node_modules" node --test tests/browser/*.test.cjs
```

O catálogo requer PHP CLI 8.2+ no PATH para renderizar os templates locais. A suíte usa o JavaScript real, intercepta as requisições e simula as respostas da API, sem banco, servidor ou conta. Em cupons, o HTML é simulado e o relógio virtual permite verificar expiração e foco sem esperar o vencimento. Catálogo, favoritos, histórico e montagem usam larguras de 390 e 1440 pixels.
