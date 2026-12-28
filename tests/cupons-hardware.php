<?php
declare(strict_types=1);
require __DIR__.'/../app/cupons-hardware.php';

function oferta(string $titulo, string $regras = '', ?string $categoria = null): array
{
    return classificarCupom(['AWIN_ID'=>12, 'DESCRICAO'=>$titulo, 'CONDICOES'=>$regras,
        'CATEGORIA'=>$categoria, 'PRECO_MINIMO'=>0, 'VALOR'=>null, 'URL_DESTINO'=>'https://www.kabum.com.br/']);
}

function verificar(bool $ok, string $caso): void
{
    if (!$ok) throw new RuntimeException($caso);
}

$gpu = ['CATEGORIA'=>'GPU', 'NOME'=>'Placa de Vídeo ASUS GeForce RTX5060 8GB', 'PRECO_ATUAL'=>2499, 'CODIGO_LOJA'=>'123'];
$cupom = oferta('10% OFF em RTX 5060');
$manual = oferta('10% OFF em GPUs selecionadas', '', 'GPU');
unset($manual['AWIN_ID']);
verificar(!cupomParaProduto($manual, $gpu), 'restrição em cupom manual');
verificar(!cupomParaProduto(oferta('10% OFF em VGA', 'A partir de R$ 2,500.00'), $gpu), 'milhar internacional');
verificar(oferta('10% OFF em VGA', 'A partir de R$ 500.50')['PRECO_MINIMO'] == 500.50, 'centavos com ponto');
verificar(oferta('10% OFF em VGA', 'A partir de R$ 2,500')['VALOR'] === null, 'mínimo ambíguo');
verificar(cupomParaProduto($cupom, $gpu), 'modelo com ou sem espaço');
verificar(!cupomParaProduto(oferta('10% OFF RTX 5070'), $gpu), 'outro modelo');
foreach (['RTX 5060 ou RTX 5070', 'RTX 5070 ou RTX 5060'] as $modelos) {
    verificar(cupomParaProduto(oferta($modelos.' 8GB'), $gpu), 'modelo alternativo');
    verificar(!cupomParaProduto(oferta($modelos.' 16GB'), $gpu), 'capacidade independente da alternativa');
}
verificar(!cupomParaProduto(oferta('RTX 5080 ou RTX 5070'), $gpu), 'nenhum modelo compatível');
$direto = oferta('10% OFF em RTX 5060');
$direto['URL_DESTINO'] .= 'produto/123/';
verificar(cupomParaProduto($direto, $gpu), 'destino compatível');
foreach (['RTX 5070', 'MSI', 'exclusivo para RTX 5070'] as $regra) {
    $direto['CONDICOES'] = $regra;
    verificar(!cupomParaProduto($direto, $gpu), 'destino não substitui regras comerciais');
}
$direto['CONDICOES'] = '';
$direto['URL_DESTINO'] = 'https://www.kabum.com.br/produto/456';
verificar(!cupomParaProduto($direto, $gpu), 'destino incorreto');
verificar(!cupomParaProduto(oferta('10% OFF em produtos AMD'), $gpu), 'outra marca');
verificar(!cupomParaProduto(oferta('10% OFF em VGA', 'A partir de R$ 2.500,00'), $gpu), 'compra mínima');
verificar(!cupomParaProduto(oferta('10% OFF em VGA', 'acima de R$ 2.499,00'), $gpu), 'mínimo exclusivo');
verificar(!cupomParaProduto(oferta('10% OFF em VGA 16GB'), $gpu), 'memória');
verificar(!cupomParaProduto(oferta('10% OFF em GPUs selecionadas'), $gpu), 'seleção sem confirmação');
verificar(cupomParaProduto(oferta('10% OFF em toda a loja'), $gpu), 'geral');
verificar(cupomParaProduto(oferta('Oferta especial', '', 'GPU'), $gpu), 'correção manual');
foreach ([null, 'GPU'] as $categoria) {
    verificar(!cupomParaProduto(oferta('10% OFF em VGA', 'exceto ASUS', $categoria), $gpu), 'exclusão de marca');
    verificar(!cupomParaProduto(oferta('10% OFF em VGA', 'não vale para ASUS', $categoria), $gpu), 'exclusão nas condições');
    verificar(!cupomParaProduto(oferta('10% OFF em VGA selecionadas', '', $categoria), $gpu), 'seleção sem confirmação manual');
    verificar(cupomParaProduto(oferta('10% OFF em VGA ASUS ou MSI', '', $categoria), $gpu), 'alternativa de marca');
    verificar(!cupomParaProduto(oferta('10% OFF em VGA MSI ou Gigabyte', '', $categoria), $gpu), 'nenhuma alternativa');
}
verificar(estimarCupom($cupom, 2499)['total'] === 2249.1, 'percentual');
verificar(estimarCupom(oferta('R$100 de desconto em SSD'), 899.90)['total'] === 799.9, 'fixo');
foreach (['até 10% OFF em VGA', '10% OFF em VGA limitado a R$ 50', '5% OFF ou 10% OFF em SSD'] as $titulo) {
    verificar(oferta($titulo)['VALOR'] === null, $titulo);
}
foreach (['TV 4K', 'Notebook com SSD e RAM', 'Produtos selecionados', 'Celular com 8GB de RAM'] as $titulo) {
    verificar(oferta($titulo)['CATEGORIAS'] === [], $titulo);
}
verificar(oferta('Monitor gamer')['CATEGORIAS'] === ['PERIFERICOS'], 'monitor');
verificar(oferta('Water cooler')['CATEGORIAS'] === ['WATER_COOLER'], 'water cooler');
verificar(oferta('5% OFF', 'Placas-mãe ASRock')['CATEGORIAS'] === ['PLACA_MAE'], 'condições');
echo "Classificação e estimativas OK\n";
