<?php
// Evita que o navegador/proxy reutilize uma versão antiga desta página.
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
require_once __DIR__ . '/includes/functions.php';

$data = load_data();

// Endpoint leve para atualizar o placar sem recarregar a página.
if (($_GET['api'] ?? '') === 'ranking') {
    header('Content-Type: application/json; charset=UTF-8');

    $apiRanking = processed_ranking($data['ranking'] ?? []);
    $apiRegistered = total_registered($apiRanking);
    $apiGoal = (int)($data['meta']['goal_total'] ?? 0);

    echo json_encode([
        'ranking' => array_map(static fn(array $item): array => [
            'name' => (string)$item['name'],
            'current' => (int)$item['current'],
            'target' => (int)$item['target'],
            'percent' => (int)$item['percent'],
            'color' => (string)$item['color'],
        ], $apiRanking),
        'registered' => $apiRegistered,
        'goal_total' => $apiGoal,
        'active_units' => active_units_count($apiRanking),
        'updated_at' => (string)($data['campaign']['last_update'] ?? ''),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Cache busting: muda automaticamente a URL quando CSS/JS é atualizado.
$styleVersion = @filemtime(__DIR__ . '/assets/css/style.css') ?: time();
$mainJsVersion = @filemtime(__DIR__ . '/assets/js/main.js') ?: time();
$animationsJsVersion = @filemtime(__DIR__ . '/assets/js/animations.js') ?: time();
$advancedJsVersion = @filemtime(__DIR__ . '/assets/js/advanced.js') ?: time();
$experienceJsVersion = @filemtime(__DIR__ . '/assets/js/experience.js') ?: time();
$campaign = $data['campaign'];
$meta     = $data['meta'];
$categories = processed_categories($data['categories']);
$categoryDonut = category_donut($categories);
$hl       = $data['highlights'];
$cta      = $data['cta'];

$ranking       = processed_ranking($data['ranking']);
$registered    = total_registered($ranking);
$activeUnits   = active_units_count($ranking);
$totalUnits    = count($ranking);
$goalTotal     = (int)$meta['goal_total'];
$metaPercent   = round(pct($registered, $goalTotal));
$metaBarWidth  = min(100, pct($registered, $goalTotal, true));
$metaExcess    = max(0, $metaPercent - 100);
$hudLabel      = $metaExcess > 0 ? $metaExcess . '% acima da meta' : $metaPercent . '%';

$podiumItems = podium($ranking);
$retaFinal   = reta_final($ranking);

$maxBar = max(array_column($ranking, 'current')) ?: 1;

/**
 * Dados do pop-up de unidades que bateram a meta.
 * Usa as funções específicas do pop-up quando disponíveis.
 */
if (function_exists('lerDadosPopup')) {
    $dadosPopup = lerDadosPopup();
} else {
    // Fallback compatível caso o pop-up esteja salvo dentro do data.json principal.
    $dadosPopup = isset($data['popup']) && is_array($data['popup'])
        ? $data['popup']
        : [
            'popup_ativo' => false,
            'unidades_selecionadas' => []
        ];
}

$limitePopups = defined('POPUP_MAX_UNITS') ? (int)POPUP_MAX_UNITS : 12;
$unidadesSelecionadas = isset($dadosPopup['unidades_selecionadas']) && is_array($dadosPopup['unidades_selecionadas'])
    ? array_slice($dadosPopup['unidades_selecionadas'], 0, $limitePopups)
    : [];

$mostrarPopup = !empty($dadosPopup['popup_ativo']) && count($unidadesSelecionadas) > 0;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($campaign['title']) ?> — Painel da Campanha</title>
<meta name="description" content="Acompanhe em tempo real o progresso da campanha <?= h($campaign['title']) ?>, do <?= h($campaign['series_name']) ?>.">
<script>document.documentElement.classList.add('js');</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css?v=<?= $styleVersion ?>">
<link rel="icon" type="image/png" href="https://i.imgur.com/An7uN59.png">
</head>
<body class="is-loading">

<div id="site-loader" class="site-loader" role="status" aria-live="polite" aria-label="Carregando o painel">
    <div class="loader-clapper" aria-hidden="true">
        <span class="loader-clapper__top"></span>
        <span class="loader-clapper__body"><i></i><i></i><i></i></span>
    </div>
    <strong>Preparando a próxima cena</strong>
    <span class="loader-caption">Missão Maranhão</span>
</div>

<div class="story-progress" aria-hidden="true">
    <div class="story-progress__fill"></div>
</div>

<aside class="campaign-hud" aria-label="Progresso geral da campanha" data-current="<?= $registered ?>" data-goal="<?= $goalTotal ?>">
    <div class="campaign-hud__topline">
        <strong class="campaign-hud__value" data-hud-value aria-live="polite"><?= h($hudLabel) ?></strong>
    </div>
    <div class="campaign-hud__track" aria-hidden="true">
        <span data-hud-fill style="width: <?= $metaBarWidth ?>%"></span>
    </div>
</aside>

<button
    class="tour-help-button"
    type="button"
    data-tour-replay
    aria-label="Ver o tour guiado novamente"
    title="Ver o tour guiado novamente"
>?</button>

<header class="hero">
    <div class="hero-spotlight" aria-hidden="true"></div>
    <div class="hero-grain" aria-hidden="true"></div>
    <div class="hero-particles" aria-hidden="true">
        <?php for ($particle = 0; $particle < 10; $particle++): ?><span></span><?php endfor; ?>
    </div>
    <div class="hero-inner wrap">
        <button class="hero-art hero-clapper" type="button" aria-label="Claquete interativa" data-easter-clapper>
            <svg width="96" height="96" viewBox="0 0 96 96" fill="none">
                <rect x="4" y="30" width="24" height="46" rx="4" fill="rgba(255,255,255,0.08)" stroke="rgba(255,255,255,0.3)" stroke-width="1.5"/>
                <rect x="4" y="30" width="24" height="9" fill="rgba(255,255,255,0.18)"/>
                <circle cx="9" cy="34.5" r="1.6" fill="rgba(255,255,255,0.5)"/>
                <circle cx="16" cy="34.5" r="1.6" fill="rgba(255,255,255,0.5)"/>
                <circle cx="23" cy="34.5" r="1.6" fill="rgba(255,255,255,0.5)"/>
                <circle cx="62" cy="50" r="32" fill="rgba(255,255,255,0.1)" stroke="var(--gold)" stroke-width="2"/>
                <path d="M52 36L78 50L52 64V36Z" fill="var(--gold)"/>
            </svg>
        </button>
        <div class="brand">
            <?php if (!empty($campaign['logo_url'])): ?>
                <img class="brand-logo" src="<?= h($campaign['logo_url']) ?>" alt="<?= h($campaign['series_name']) ?>">
            <?php else: ?>
                <span class="brand-icon">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M9 8L17 12L9 16V8Z" fill="#1b1f6b"/><circle cx="12" cy="12" r="10.5" stroke="#1b1f6b" stroke-width="1.5"/></svg>
                </span>
                <?= h($campaign['series_name']) ?>
            <?php endif; ?>
        </div>
        <h1 class="hero-title"><?= h($campaign['title']) ?></h1>
        <p class="hero-motto" aria-label="Cada história move o Maranhão">
            <span data-typewriter>Cada história move o Maranhão.</span><i aria-hidden="true"></i>
        </p>
        <p class="hero-sub">⏱ Encerra em: <?= h(format_date_pt($campaign['end_date'])) ?></p>

        <div class="countdown" id="cd-end">
            <div class="cell"><div class="num" id="cd-days">00</div><div class="label">dias</div></div>
            <div class="cell"><div class="num" id="cd-hours">00</div><div class="label">horas</div></div>
            <div class="cell"><div class="num" id="cd-mins">00</div><div class="label">min</div></div>
            <div class="cell"><div class="num" id="cd-secs">00</div><div class="label">seg</div></div>
        </div>

        <p class="hero-updated" data-updated-at="<?= h($campaign['last_update']) ?>">Última atualização: <?= h(format_datetime_short($campaign['last_update'])) ?></p>
    </div>
</header>
<div class="film-strip"></div>

<main class="wrap">

    <!-- Stats -->
    <section class="stats-grid" aria-label="Indicadores gerais">
        <div class="stat-card">
            <svg class="stat-icon" viewBox="0 0 40 40" fill="none" aria-hidden="true">
                <circle cx="20" cy="20" r="16" stroke="#2eab63" stroke-width="2.4" opacity="0.55"/>
                <circle cx="20" cy="20" r="4" fill="#2eab63" opacity="0.55"/>
                <circle cx="20" cy="8" r="2.6" fill="#2eab63" opacity="0.4"/>
                <circle cx="32" cy="20" r="2.6" fill="#2eab63" opacity="0.4"/>
                <circle cx="20" cy="32" r="2.6" fill="#2eab63" opacity="0.4"/>
                <circle cx="8" cy="20" r="2.6" fill="#2eab63" opacity="0.4"/>
            </svg>
            <div class="eyebrow">Meta estadual</div>
            <div class="big" data-stat="goal-total"><?= $goalTotal ?> histórias</div>
            <div class="fine">Progresso da meta</div>
            <div class="progress-track race-track"><div class="progress-fill" style="width: <?= $metaBarWidth ?>%"></div></div>
            <div class="progress-scale"><span>0</span><span>10</span><span>20</span><span>30</span><span>40</span><span>50</span><span>60</span><span>70</span><span>80</span><span>90</span><span>100</span></div>
        </div>
        <div class="stat-card">
            <svg class="stat-icon" viewBox="0 0 40 40" fill="none" aria-hidden="true">
                <rect x="6" y="14" width="26" height="17" rx="3" stroke="#3d40df" stroke-width="2.2" opacity="0.5"/>
                <rect x="14" y="9" width="10" height="6" rx="2" stroke="#3d40df" stroke-width="2.2" opacity="0.5"/>
                <circle cx="19" cy="22.5" r="5.5" stroke="#3d40df" stroke-width="2.2" opacity="0.5"/>
            </svg>
            <div class="eyebrow">Inscrições realizadas</div>
            <div class="big" data-stat="registered"><?= $registered ?></div>
            <div class="fine">de <?= $goalTotal ?> histórias</div>
        </div>
        <div class="stat-card" data-stat-card="meta-percent">
            <div class="eyebrow">% da meta concluída</div>
            <div class="meta-progress-display" data-meta-percent="<?= $metaPercent ?>">
                <?php if ($metaExcess > 0): ?>
                    <div class="goal-excess-tag goal-excess-tag--summary">
                        <?= $metaExcess ?>% acima da meta
                    </div>
                <?php else: ?>
                    <div class="donut" style="--p: <?= $metaPercent ?>" data-label="<?= $metaPercent ?>%"></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="stat-card">
            <svg class="stat-icon" viewBox="0 0 40 40" fill="none" aria-hidden="true">
                <path d="M13 21V10.5a2.2 2.2 0 0 1 4.4 0V19M17.4 18.5V8.5a2.2 2.2 0 0 1 4.4 0V19M21.8 19v-6.5a2.2 2.2 0 0 1 4.4 0V19M26.2 21v-3.5a2.2 2.2 0 0 1 4.4 0v8.5c0 5.5-3.8 9-9.3 9-4.4 0-7.2-2.5-9-6.3l-2.6-5.4a2.2 2.2 0 0 1 3.9-1.9l1.8 2.8" stroke="#e8546f" stroke-width="2" opacity="0.55" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <div class="eyebrow">Unidades ativas</div>
            <div class="big" data-stat="active-units"><?= $activeUnits ?></div>
            <div class="fine">de <?= $totalUnits ?> regionais</div>
        </div>
    </section>

    <!-- Categorias da meta -->
    <section class="story-category-section" aria-label="Progresso por categoria">
        <div class="section-title"><h2>🎯 Progresso por Categoria</h2></div>
        <p class="section-sub">Histórias registradas, por categoria de agente</p>

        <div class="category-chart-card">
            <div class="category-donut" style="background: conic-gradient(<?= $categoryDonut['gradient'] ?>)">
                <span class="category-donut-hole">
                    <strong><?= $categoryDonut['total'] ?></strong>
                    <small>histórias</small>
                </span>
            </div>
            <ul class="category-legend">
                <?php foreach ($categoryDonut['segments'] as $seg): ?>
                <li>
                    <i style="background: <?= $seg['color'] ?>"></i>
                    <span class="cl-name"><?= h($seg['name']) ?></span>
                    <span class="cl-value"><?= $seg['current'] ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>

    <!-- Grande Prêmio -->
    <section class="ranking-section" aria-label="Ranking das unidades">
        <div class="section-title"><h2>🏆 Grande Prêmio — Corrida por Histórias</h2></div>
        <p class="section-sub">Ranking das unidades por total de histórias registradas</p>

        <div class="legend">
            <span><i style="background:var(--red)"></i>&lt; 65%</span>
            <span><i style="background:var(--yellow)"></i>65% – 89%</span>
            <span><i style="background:var(--green)"></i>≥ 90%</span>
        </div>

        <div class="podium">
            <?php
                $medalClasses = ['gold', 'silver', 'bronze'];
                $medals = ['🥇', '🥈', '🥉'];
            ?>
            <?php foreach ($podiumItems as $i => $p): ?>
            <div class="podium-card <?= $medalClasses[$i] ?>" data-unit="<?= h($p['name']) ?>" data-current="<?= (int)$p['current'] ?>" data-target="<?= (int)$p['target'] ?>" data-percent="<?= (int)$p['percent'] ?>">
                <span class="podium-flag" aria-hidden="true">🏁</span>
                <span class="podium-shoe" aria-hidden="true">👟</span>
                <div class="podium-medal"><?= $medals[$i] ?></div>
                <div class="podium-name"><?= h($p['name']) ?></div>
                <?php
                    // Status automático da unidade no pódio.
                    $metaBatida = (int)$p['target'] > 0
                        && (int)$p['current'] >= (int)$p['target'];
                ?>
                <span class="podium-badge <?= $metaBatida ? 'podium-badge--done' : 'podium-badge--pending' ?>">
                    <?= $metaBatida ? 'Finalizado!' : 'Em Breve' ?>
                </span>
                <div class="podium-track race-track"><div class="c-<?= $p['color'] ?>" style="width: <?= min(100,$p['percent']) ?>%"></div></div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="rank-list">
            <?php foreach ($ranking as $i => $r): ?>
            <?php $rankExcess = max(0, $r['percent'] - 100); ?>
            <div class="rank-row<?= $rankExcess > 0 ? ' rank-row--over-goal' : '' ?>" data-unit="<?= h($r['name']) ?>" data-current="<?= (int)$r['current'] ?>" data-target="<?= (int)$r['target'] ?>" data-percent="<?= (int)$r['percent'] ?>">
                <div class="rank-pos"><?= $i + 1 ?>º</div>
                <div>
                    <div class="rank-name"><?= h($r['name']) ?></div>
                    <div class="rank-track race-track"><div class="c-<?= $r['color'] ?>" style="width: <?= min(100,$r['percent']) ?>%"></div></div>
                </div>
                <div class="rank-fig"><small data-field="fraction"><?= $r['current'] ?>/<?= $r['target'] ?></small></div>
                <?php if ($rankExcess > 0): ?>
                    <div class="rank-fig goal-excess-tag goal-excess-tag--compact" data-field="percent">
                        <?= $rankExcess ?>% acima da meta
                    </div>
                <?php else: ?>
                    <div class="rank-fig t-<?= $r['color'] ?>" data-field="percent"><?= $r['percent'] ?>%</div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Bar chart -->
    <section aria-label="Histórias por unidade">
        <div class="section-title"><h2>📊 Histórias por Unidade</h2></div>
        <p class="section-sub">Volume absoluto de histórias registradas por regional</p>
        <div class="bar-chart">
            <div class="bars">
                <?php foreach ($ranking as $r): ?>
                <div class="bar-col">
                    <div class="bar-val"><?= $r['current'] ?></div>
                    <div class="bar-rect c-<?= $r['color'] ?>" style="height: <?= max(4, round(($r['current'] / $maxBar) * 100)) ?>%"></div>
                    <div class="bar-name"><?= h(short_label($r['name'])) ?></div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="chart-legend">
                <span><i class="c-green"></i>Meta batida</span>
                <span><i class="c-yellow"></i>Em andamento</span>
                <span><i class="c-red"></i>Atenção</span>
            </div>
        </div>
    </section>

    <!-- Destaques -->
    <section aria-label="Destaques da semana">
        <div class="section-title"><h2>🎞️ Destaques da Semana</h2></div>
        <p class="section-sub">Personagens em cena</p>
        <div class="highlights-grid">
            <div class="hl-card blue-tint">
                <div class="hl-eyebrow">⭐ Unidade destaque</div>
                <div class="hl-title"><?= h($hl['unidade_destaque']['title']) ?></div>
                <div class="hl-desc"><?= h($hl['unidade_destaque']['desc']) ?></div>
            </div>
            <div class="hl-card mid">
                <div class="hl-eyebrow">📈 Maior evolução</div>
                <div class="hl-title"><?= h($hl['maior_evolucao']['title']) ?></div>
                <div class="hl-desc"><?= h($hl['maior_evolucao']['desc']) ?></div>
            </div>
            <div class="hl-card good">
                <div class="hl-eyebrow">🎯 Meta batida</div>
                <div class="hl-title"><?= h($hl['meta_batida']['title']) ?></div>
                <div class="hl-desc"><?= h($hl['meta_batida']['desc']) ?></div>
        </div>
       </div>
        <div class="hl-card quote-card">
                <span class="quote-mark" aria-hidden="true">“</span>
                <div class="quote-eyebrow">História da semana</div>
                <div class="quote-text">"<?= h($hl['historia_semana']['quote']) ?>"</div>
                <div class="quote-by"><?= h($hl['historia_semana']['author']) ?> • <?= h($hl['historia_semana']['role']) ?> · <?= h($hl['historia_semana']['unit']) ?></div>
        </div>
    </section>

    <?php if (!empty($retaFinal)): ?>
    <!-- Reta final -->
    <section aria-label="Reta final">
        <div class="reta-box">
            <div class="reta-head"><span class="reta-flag" aria-hidden="true">🏁</span> Reta Final</div>
            <p class="reta-desc">Estas unidades estão a poucas histórias de bater a meta. Um empurrãozinho fecha o take.</p>
            <?php foreach ($retaFinal as $r): ?>
            <?php $retaExcess = max(0, $r['percent'] - 100); ?>
            <div class="reta-row">
                <div class="reta-falta"><b><?= $r['falta'] ?></b><?= $r['falta'] === 1 ? 'falta' : 'faltam' ?></div>
                <div>
                    <div class="reta-name"><?= h($r['name']) ?></div>
                    <div class="rank-track race-track"><div class="c-<?= $r['color'] ?>" style="width: <?= min(100,$r['percent']) ?>%"></div></div>
                </div>
                <?php if ($retaExcess > 0): ?>
                    <div class="reta-pct goal-excess-tag goal-excess-tag--compact">
                        <?= $retaExcess ?>% acima da meta
                    </div>
                <?php else: ?>
                    <div class="reta-pct"><?= $r['percent'] ?>%</div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

</main>

<div class="cta">
    <div class="wrap cta-inner">
        <div>
            <h2><?= h($cta['heading']) ?></h2>
            <p><?= h($cta['text']) ?></p>
            <a class="cta-btn" href="<?= h($cta['button_url']) ?>"><?= h($cta['button_text']) ?> →</a>
        </div>
        <div class="cta-right">
            <div class="cta-qr">
                <?php if (!empty($cta['qr_code_url'])): ?>
                    <img src="<?= h($cta['qr_code_url']) ?>" alt="QR Code para acessar o site da campanha">
                <?php else: ?>
                    <svg viewBox="0 0 100 100" fill="none" aria-hidden="true">
                        <rect x="8" y="8" width="28" height="28" rx="3" stroke="currentColor" stroke-width="6"/>
                        <rect x="64" y="8" width="28" height="28" rx="3" stroke="currentColor" stroke-width="6"/>
                        <rect x="8" y="64" width="28" height="28" rx="3" stroke="currentColor" stroke-width="6"/>
                        <rect x="18" y="18" width="8" height="8" fill="currentColor"/>
                        <rect x="74" y="18" width="8" height="8" fill="currentColor"/>
                        <rect x="18" y="74" width="8" height="8" fill="currentColor"/>
                        <rect x="64" y="64" width="10" height="10" fill="currentColor"/>
                        <rect x="80" y="64" width="10" height="10" fill="currentColor"/>
                        <rect x="64" y="80" width="10" height="10" fill="currentColor"/>
                        <rect x="80" y="80" width="10" height="10" fill="currentColor"/>
                    </svg>
                    <span>QR Code</span>
                <?php endif; ?>
            </div>
            <div class="cta-tagline"><span class="accent"><?= h($cta['tagline']) ?></span></div>
            <div class="cta-meta">Próxima atualização: <?= h(format_datetime_short($campaign['next_update'])) ?></div>
        </div>
    </div>
</div>

<footer class="wrap">
    <?= h($campaign['org']) ?> · Painel <?= h($campaign['title']) ?> · <?= h($campaign['series_name']) ?> — <?= h($campaign['edition']) ?>
</footer>
<p class="admin-link">© 2026 Sebrae. Todos os direitos reservados.</p>
<p class="admin-link"><a href="admin.php">Painel Administrativo(para funcionários)</a></p>

<?php if ($mostrarPopup): ?>
<div
    id="popup-overlay"
    class="popup-overlay"
    aria-hidden="true"
>
    <div
        id="popup-container"
        class="popup-container"
        role="dialog"
        aria-modal="true"
        aria-labelledby="popup-title"
    >
        <button
            id="popup-close"
            class="popup-close"
            type="button"
            aria-label="Fechar pop-up"
        >
            &times;
        </button>

        <?php if (count($unidadesSelecionadas) > 1): ?>
        <button
            id="popup-prev"
            class="popup-arrow popup-arrow--prev"
            type="button"
            aria-label="Slide anterior"
        >
            &#8592;
        </button>
        <?php endif; ?>

        <div class="popup-content">
            <div class="popup-celebration-icon" aria-hidden="true">★</div>

            <div class="popup-heading">
                <span class="popup-eyebrow">DESTAQUE DO MÊS</span>
                <h2 id="popup-title">Meta alcançada!</h2>
                <p>Confira as unidades que se destacaram neste mês.</p>
            </div>

            <div class="popup-slides">
                <?php foreach ($unidadesSelecionadas as $indice => $unidade): ?>
                <article
                    class="popup-slide <?= $indice === 0 ? 'is-active' : '' ?>"
                    data-slide="<?= $indice ?>"
                    aria-hidden="<?= $indice === 0 ? 'false' : 'true' ?>"
                >
                    <span class="popup-slide-number">
                        Unidade <?= $indice + 1 ?> de <?= count($unidadesSelecionadas) ?>
                    </span>

                    <h3>
                        <?= h((string)($unidade['nome'] ?? 'Unidade Sebrae')) ?>
                    </h3>

                    <p>
                        <?php
                        $mensagemPopup = (string)($unidade['mensagem'] ?? 'Parabéns por bater a meta!');
                        // Compatível tanto com mensagem salva pura quanto já convertida com htmlspecialchars().
                        echo h(html_entity_decode($mensagemPopup, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        ?>
                    </p>
                </article>
                <?php endforeach; ?>
            </div>

            <?php if (count($unidadesSelecionadas) > 1): ?>
            <div
                class="popup-indicators"
                aria-label="Navegação dos slides"
            >
                <?php foreach ($unidadesSelecionadas as $indice => $_): ?>
                <button
                    type="button"
                    class="popup-indicator <?= $indice === 0 ? 'is-active' : '' ?>"
                    data-slide-target="<?= $indice ?>"
                    aria-label="Ir para slide <?= $indice + 1 ?>"
                    <?= $indice === 0 ? 'aria-current="true"' : '' ?>
                ></button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <?php if (count($unidadesSelecionadas) > 1): ?>
        <button
            id="popup-next"
            class="popup-arrow popup-arrow--next"
            type="button"
            aria-label="Próximo slide"
        >
            &#8594;
        </button>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<script>const MISSAO_END_DATE = <?= json_encode($campaign['end_date']) ?>;</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/ScrollTrigger.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/MotionPathPlugin.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/canvas-confetti/1.9.3/confetti.browser.min.js"></script>
<script src="assets/js/experience.js?v=<?= $experienceJsVersion ?>"></script>
<script src="assets/js/advanced.js?v=<?= $advancedJsVersion ?>"></script>
<script src="assets/js/animations.js?v=<?= $animationsJsVersion ?>"></script>
<script src="assets/js/main.js?v=<?= $mainJsVersion ?>"></script>
<script>
window.setTimeout(function () {
    if (window.MISSAO_LOADER_DONE) return;
    var loader = document.getElementById('site-loader');
    if (loader) loader.remove();
    var skeletons = document.querySelectorAll('.skeleton-layer');
    for (var i = 0; i < skeletons.length; i++) skeletons[i].remove();
    var skeletonHosts = document.querySelectorAll('.skeleton-host');
    for (var j = 0; j < skeletonHosts.length; j++) skeletonHosts[j].classList.remove('skeleton-host');
    document.body.classList.remove('is-loading');
    window.MISSAO_LOADER_DONE = true;
    document.dispatchEvent(new CustomEvent('missao:loader-finalizado'));
}, 3500);
</script>
</body>
</html>
