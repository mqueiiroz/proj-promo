<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/selo-preco.php';
require dirname(__DIR__) . '/app/categorias.php';

function conferir(bool $ok, string $caso): void
{
    if (!$ok) {
        throw new RuntimeException('Falha: ' . $caso);
    }
}

$agora = new DateTimeImmutable('2026-12-28 12:00:00', new DateTimeZone('America/Manaus'));
$produto = ['disponivel' => true, 'preco' => '800.00'];

// 3 amostras em 30 dias com média 1000.00 => queda de 20%
$hist30 = [
    ['data' => '2026-12-05 10:00:00', 'preco' => '1100.00'],
    ['data' => '2026-12-15 10:00:00', 'preco' => '1100.00'],
    ['data' => '2026-12-27 10:00:00', 'preco' => '800.00'],
];
$selo = calcularSeloPreco($produto, $hist30, $agora);
conferir($selo !== null && $selo['nivel'] === 'bom_preco' && $selo['janela_dias'] === 30
    && $selo['media'] === '1000.00' && $selo['economia_pct'] === 20 && $selo['amostras'] === 3, 'bom preço 30 dias');

// 3 amostras em 30 dias sem queda >= 5% não deve cair para média antiga de 90 dias
$histEstavel = [
    ['data' => '2026-10-15 10:00:00', 'preco' => '1500.00'],
    ['data' => '2026-10-20 10:00:00', 'preco' => '1500.00'],
    ['data' => '2026-12-05 10:00:00', 'preco' => '810.00'],
    ['data' => '2026-12-15 10:00:00', 'preco' => '805.00'],
    ['data' => '2026-12-27 10:00:00', 'preco' => '800.00'],
];
conferir(calcularSeloPreco($produto, $histEstavel, $agora) === null, 'estável em 30 dias não usa 90 dias');

// Menos de 3 amostras em 30 dias => usa janela de 90 dias
$hist90 = [
    ['data' => '2026-10-15 10:00:00', 'preco' => '1200.00'],
    ['data' => '2026-10-25 10:00:00', 'preco' => '1000.00'],
    ['data' => '2026-12-27 10:00:00', 'preco' => '800.00'],
];
$selo90 = calcularSeloPreco($produto, $hist90, $agora);
conferir($selo90 !== null && $selo90['janela_dias'] === 90 && $selo90['economia_pct'] === 20, 'fallback 90 dias');

// Produto indisponível ou histórico curto não recebe selo
conferir(calcularSeloPreco(['disponivel' => false, 'preco' => '800.00'], $hist30, $agora) === null, 'indisponível');
conferir(calcularSeloPreco($produto, array_slice($hist30, 0, 2), $agora) === null, 'poucas amostras');

// Categorias SEO
$categorias = categoriasCatalogo();
conferir(count($categorias) === 10, 'dez categorias');
conferir(categoriaPorSlug('placas-de-video')['codigo'] === 'GPU', 'slug GPU');
conferir(categoriaPorSlug('inexistente') === null, 'slug inválido');
foreach ($categorias as $slug => $cat) {
    conferir($cat['slug'] === $slug && preg_match('/^[a-z0-9-]+$/', $slug) === 1, 'slug válido ' . $slug);
    conferir($cat['titulo'] !== '' && $cat['descricao'] !== '' && $cat['resumo'] !== '', 'metadados ' . $slug);
}

echo "Selo de preço e categorias SEO OK\n";
