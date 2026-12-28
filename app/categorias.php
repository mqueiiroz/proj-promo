<?php
declare(strict_types=1);

function categoriasCatalogo(): array
{
    return [
        'placas-de-video' => [
            'slug' => 'placas-de-video',
            'codigo' => 'GPU',
            'titulo' => 'Placas de vídeo',
            'descricao' => 'Compare ofertas de placas de vídeo (GPU) por loja, filtre por faixa de preço e acompanhe o histórico no Radar Hardware.',
            'resumo' => 'GPUs para jogos, criação e trabalho com preços e histórico monitorados.',
        ],
        'processadores' => [
            'slug' => 'processadores',
            'codigo' => 'CPU',
            'titulo' => 'Processadores',
            'descricao' => 'Acompanhe ofertas de processadores (CPU) Intel e AMD, compare preços e consulte o histórico no Radar Hardware.',
            'resumo' => 'CPUs de entrada, intermediárias e topo de linha com acompanhamento de preços.',
        ],
        'ssds' => [
            'slug' => 'ssds',
            'codigo' => 'SSD',
            'titulo' => 'SSDs',
            'descricao' => 'Encontre ofertas de SSDs SATA e NVMe com histórico de preços e comparação entre lojas no Radar Hardware.',
            'resumo' => 'Unidades SSD para acelerar inicialização, jogos e transferências.',
        ],
        'memorias-ram' => [
            'slug' => 'memorias-ram',
            'codigo' => 'RAM',
            'titulo' => 'Memórias RAM',
            'descricao' => 'Filtre ofertas de memórias RAM DDR4 e DDR5 por loja e faixa de preço e veja o histórico no Radar Hardware.',
            'resumo' => 'Módulos e kits de memória RAM monitorados para upgrades de PC.',
        ],
        'fontes' => [
            'slug' => 'fontes',
            'codigo' => 'FONTE',
            'titulo' => 'Fontes de alimentação',
            'descricao' => 'Confira ofertas de fontes de alimentação para PC com histórico de preços e alertas no Radar Hardware.',
            'resumo' => 'Fontes com diferentes potências e certificações para sua montagem.',
        ],
        'placas-mae' => [
            'slug' => 'placas-mae',
            'codigo' => 'PLACA_MAE',
            'titulo' => 'Placas-mãe',
            'descricao' => 'Explore ofertas de placas-mãe com histórico de preços e comparação por loja no Radar Hardware.',
            'resumo' => 'Placas-mãe para diferentes plataformas e orçamentos.',
        ],
        'gabinetes' => [
            'slug' => 'gabinetes',
            'codigo' => 'GABINETE',
            'titulo' => 'Gabinetes',
            'descricao' => 'Veja ofertas de gabinetes gamer e ATX com histórico de preços no Radar Hardware.',
            'resumo' => 'Gabinetes com foco em fluxo de ar, espaço interno e custo-benefício.',
        ],
        'air-coolers' => [
            'slug' => 'air-coolers',
            'codigo' => 'COOLER',
            'titulo' => 'Air coolers',
            'descricao' => 'Acompanhe ofertas de air coolers para processador com histórico de preços no Radar Hardware.',
            'resumo' => 'Refrigeração a ar para manter a temperatura do processador sob controle.',
        ],
        'water-coolers' => [
            'slug' => 'water-coolers',
            'codigo' => 'WATER_COOLER',
            'titulo' => 'Water coolers',
            'descricao' => 'Compare ofertas de water coolers AIO com histórico de preços e alertas no Radar Hardware.',
            'resumo' => 'Refrigeração líquida para setups de alto desempenho.',
        ],
        'hds' => [
            'slug' => 'hds',
            'codigo' => 'HD',
            'titulo' => 'HDs',
            'descricao' => 'Encontre ofertas de HDs internos para armazenamento de grande capacidade com histórico no Radar Hardware.',
            'resumo' => 'Discos rígidos para backup, mídia e arquivos volumosos.',
        ],
    ];
}

function categoriaPorSlug(string $slug): ?array
{
    $categorias = categoriasCatalogo();
    return $categorias[$slug] ?? null;
}
