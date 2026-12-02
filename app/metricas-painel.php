<?php if ($metricas === null): ?>
    <p class="mensagem" role="alert">As métricas estão temporariamente indisponíveis.</p>
<?php else: ?>
    <section class="monitoramento" aria-labelledby="periodo-metricas">
        <h2 id="periodo-metricas">Últimos 30 dias</h2>
        <p>Visitas contam aberturas de páginas. Cliques contam ações no botão “Ver na loja”.</p>
        <p>Visitas <strong><?= number_format(array_sum(array_column($metricas, 'VISITAS')), 0, ',', '.') ?></strong> ·
            Cliques <strong><?= number_format(array_sum(array_column($metricas, 'CLIQUES')), 0, ',', '.') ?></strong></p>
        <?php if ($metricas === []): ?>
            <p>Nenhuma métrica registrada no período.</p>
        <?php else: ?>
            <div class="tabela-eventos" role="region" aria-labelledby="periodo-metricas" tabindex="0">
                <table aria-label="Visitas e cliques por dia">
                    <thead><tr><th scope="col">Dia (Manaus)</th><th scope="col">Visitas</th><th scope="col">Cliques</th></tr></thead>
                    <tbody>
                        <?php foreach ($metricas as $dia): ?>
                            <tr>
                                <th scope="row"><?= (new DateTimeImmutable($dia['DIA']))->format('d/m/Y') ?></th>
                                <td><?= number_format((int) $dia['VISITAS'], 0, ',', '.') ?></td>
                                <td><?= number_format((int) $dia['CLIQUES'], 0, ',', '.') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
