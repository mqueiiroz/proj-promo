<?php
declare(strict_types=1);

const CATEGORIAS_CUPOM = [
    'GPU'=>'Placas de vídeo', 'CPU'=>'Processadores', 'RAM'=>'Memórias RAM',
    'SSD'=>'SSDs', 'HD'=>'HDs', 'PLACA_MAE'=>'Placas-mãe', 'FONTE'=>'Fontes',
    'GABINETE'=>'Gabinetes', 'COOLER'=>'Coolers', 'WATER_COOLER'=>'Water coolers',
    'PERIFERICOS'=>'Periféricos', 'GERAL'=>'Toda a loja',
];

function textoCupom(string $valor): string
{
    $valor = strtr($valor, [
        'á'=>'a','à'=>'a','ã'=>'a','â'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c',
        'Á'=>'a','À'=>'a','Ã'=>'a','Â'=>'a','É'=>'e','Ê'=>'e','Í'=>'i','Ó'=>'o','Ô'=>'o','Õ'=>'o','Ú'=>'u','Ç'=>'c'
    ]);
    return trim(preg_replace('/\s+/', ' ', strtolower($valor)));
}

function temExclusaoCupom(string $texto): bool
{
    return (bool)preg_match('/\b(?:exceto|exclui|excluindo|com excecao|nao (?:vale|(?:e )?valid[oa]|se aplica|inclui))\b/', $texto);
}

function categoriasAutomaticas(string $texto): array
{
    if (preg_match('/\b(?:notebooks?|laptops?|smartphones?|celular(?:es)?|tvs?|televisor(?:es)?|eletrodomesticos?|moveis|limpeza|geladeiras?|casa tech)\b/', $texto)) {
        return [];
    }
    if (temExclusaoCupom($texto)) return [];
    $padroes = [
        'GPU'=>'placas? (?:de )?video|gpus?|vgas?|geforce|radeon|rtx|gtx',
        'CPU'=>'processador(?:es)?|cpus?|ryzen|core i[3579]',
        'RAM'=>'memorias? ram|ram|ddr[345]', 'SSD'=>'ssds?|nvme', 'HD'=>'hds?|hdds?|discos? rigidos?',
        'PLACA_MAE'=>'placas?[ -]maes?|motherboards?', 'FONTE'=>'fontes?|psus?',
        'GABINETE'=>'gabinetes?', 'WATER_COOLER'=>'water[ -]?coolers?|refrigeracao liquida',
        'COOLER'=>'(?:air )?coolers?|ventoinhas?',
        'PERIFERICOS'=>'perifericos?|headsets?|monitor(?:es)?|teclados?|mouses?|mousepads?|webcams?',
    ];
    $categorias = [];
    foreach ($padroes as $categoria => $padrao) {
        if ($categoria === 'COOLER' && in_array('WATER_COOLER', $categorias, true)) continue;
        if (preg_match('/\b(?:'.$padrao.')\b/', $texto)) $categorias[] = $categoria;
    }
    if ($categorias) return $categorias;
    if (preg_match('/\b(?:intel|amd)\b/', $texto)) return ['CPU','GPU'];
    if (preg_match('/\basrock\b/', $texto)) return ['PLACA_MAE','GPU'];
    if (preg_match('/\b(?:toda (?:a )?loja|todo (?:o )?site|todos os produtos|site inteiro)\b/', $texto)
        && !preg_match('/\b(?:selecionados?|participantes?|da marca|da linha)\b/', $texto)) return ['GERAL'];
    return [];
}

function descontoCupom(array &$cupom, string $texto): void
{
    if ($cupom['VALOR'] !== null || preg_match('/\b(?:ate\s*(?:r\$|\d)|limitad[oa]s?\s+(?:a|em)|teto de|cashback|desconto maximo|maximo de|por cento extra)/', $texto)) return;
    preg_match_all('/(?<![\d.,])(?:r\$\s*(\d+(?:[,.]\d{1,2})?)|(\d+(?:[,.]\d{1,2})?)\s*%)\s*(?:off\b|(?:de )?desconto\b)/', $texto, $matches, PREG_SET_ORDER);
    $valores = [];
    foreach ($matches as $m) {
        $tipo = $m[1] !== '' ? 'valor' : 'percentual';
        $valor = (float)str_replace(',', '.', $m[1] !== '' ? $m[1] : $m[2]);
        if ($valor <= 0 || ($tipo === 'percentual' && $valor > 100)) return;
        $valores[$tipo.$valor] = [$tipo,$valor];
    }
    if (count($valores) === 1) [$cupom['TIPO_DESCONTO'],$cupom['VALOR']] = reset($valores);
}

function classificarCupom(array $cupom): array
{
    $texto = textoCupom($cupom['DESCRICAO'].' '.$cupom['CONDICOES']);
    $categoria = $cupom['CATEGORIA'];
    if (!isset($cupom['AWIN_ID'])) {
        $categorias = [$categoria ?: 'GERAL'];
    } else {
        $categorias = $categoria ? [$categoria] : categoriasAutomaticas($texto);
        descontoCupom($cupom, $texto);
    }
    preg_match_all('/(compra minima(?: de)?|a partir de|acima de)\s*r\$\s*(\d+(?:[.,]\d+)*)/', $texto, $minimos, PREG_SET_ORDER);
    foreach ($minimos as [, $regra, $valor]) {
        if (preg_match('/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{1,2})?$/D', $valor)) {
            $numero = str_replace(['.', ','], ['', '.'], $valor);
        } elseif (preg_match('/^(?:\d+|\d{1,3}(?:,\d{3})+)\.\d{1,2}$/D', $valor)) {
            $numero = str_replace(',', '', $valor);
        } else {
            $cupom['VALOR'] = null;
            break;
        }
        $minimo = (round((float)$numero * 100) + ($regra === 'acima de' ? 1 : 0)) / 100;
        $cupom['PRECO_MINIMO'] = max($cupom['PRECO_MINIMO'], $minimo);
    }
    $cupom['CATEGORIAS'] = $categorias;
    $cupom['ROTULOS'] = array_map(static fn($c) => CATEGORIAS_CUPOM[$c] ?? $c, $categorias);
    return $cupom;
}

function cupomParaProduto(array $cupom, array $produto): bool
{
    $categorias = $cupom['CATEGORIAS'];
    if (!in_array('GERAL', $categorias, true) && !in_array($produto['CATEGORIA'], $categorias, true)) return false;
    if ((float)$produto['PRECO_ATUAL'] < (float)$cupom['PRECO_MINIMO']) return false;
    $texto = textoCupom($cupom['DESCRICAO'].' '.$cupom['CONDICOES']);
    // Uma categoria manual não confirma a elegibilidade comercial.
    if (temExclusaoCupom($texto)) return false;
    $destino = rawurldecode($cupom['URL_DESTINO']);
    if (preg_match('~/produto/(\d+)(?:/|$|[?#&])~', $destino, $alvo)
        && $alvo[1] !== (string)$produto['CODIGO_LOJA']) return false;
    $nome = textoCupom($produto['NOME']);
    if (preg_match('/^(?:cabo|adaptador|suporte|extensor|case|dissipador|pasta termica)\b/', $nome)) return false;
    if (preg_match('/\b(?:selecionad[oa]s?|participantes?|exclusiv[oa] para)\b/', $texto)) return false;
    $marca = '(?:intel|amd|asrock|asus|gigabyte|msi|nvidia|kingston|corsair|samsung|logitech|razer|husky|hyperx|zotac|crucial|xpg|sandisk|seagate|western digital|cooler master)';
    preg_match_all('/\b'.$marca.'(?:\s+ou\s+'.$marca.')*\b/', $texto, $grupos);
    foreach ($grupos[0] as $grupo) {
        if (!preg_match('/\b(?:'.str_replace(' ou ', '|', $grupo).')\b/', $nome)) return false;
    }
    $modelo = '(?:(?:rtx|gtx|rx|ryzen [3579]|i[3579]|ddr)[ -]?\d{1,5}[a-z]*(?: super| ti| xt)?|\d+\s*(?:gb|tb|w)|[abxz]\d{3}[a-z]*)';
    preg_match_all('/\b'.$modelo.'(?:\s+ou\s+'.$modelo.')*\b/', $texto, $modelos);
    foreach ($modelos[0] as $grupo) {
        $alternativas = preg_split('/\s+ou\s+/', $grupo);
        $padroes = preg_replace('/[ -]+|(?<=[a-z])(?=\d)|(?<=\d)(?=[a-z])/', '[ -]*', $alternativas);
        if (!preg_match('/\b(?:'.implode('|', $padroes).')\b/', $nome)) return false;
    }
    return true;
}

function estimarCupom(array $cupom, float $preco): ?array
{
    if ($cupom['VALOR'] === null || $preco <= 0) return null;
    $centavos = (int)round($preco * 100);
    $valor = (float)$cupom['VALOR'];
    $economia = (int)round($cupom['TIPO_DESCONTO'] === 'valor' ? $valor * 100 : $centavos * $valor / 100);
    if ($economia <= 0 || $economia > $centavos) return null;
    return ['preco'=>$centavos / 100, 'economia'=>$economia / 100, 'total'=>($centavos - $economia) / 100];
}
