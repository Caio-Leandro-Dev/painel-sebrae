<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';

if (empty($_SESSION['admin_logged_in'])) {
    header('Location: login.php');
    exit;
}

$data = load_data();
$message = '';
$limitePopups = defined('POPUP_MAX_UNITS') ? (int)POPUP_MAX_UNITS : 12;

// Configuração padrão do pop-up dentro do mesmo data.json do painel.
// Não usamos lerDadosPopup()/salvarDadosPopup() aqui para não sobrescrever
// os demais dados da campanha.
if (!isset($data['popup']) || !is_array($data['popup'])) {
    $data['popup'] = [
        'popup_ativo' => false,
        'unidades_selecionadas' => [],
        'atualizado_em' => null,
    ];
}

// Usa a lista cadastrada em functions.php quando existir.
// O fallback mantém o admin funcional mesmo antes dessa função ser criada.
$unidadesDisponiveis = function_exists('getUnidadesDisponiveis')
    ? getUnidadesDisponiveis()
    : [
        ['id' => 'centro',   'nome' => 'Sebrae Centro'],
        ['id' => 'zona-sul', 'nome' => 'Sebrae Zona Sul'],
        ['id' => 'norte',    'nome' => 'Sebrae Norte'],
        ['id' => 'leste',    'nome' => 'Sebrae Leste'],
        ['id' => 'oeste',    'nome' => 'Sebrae Oeste'],
    ];

function dt_local(string $iso): string {
    // "2026-08-28T00:00:00" -> "2026-08-28T00:00" (formato aceito pelo <input type=datetime-local>)
    return substr($iso, 0, 16);
}
function dt_iso(string $local): string {
    $local = trim($local);
    if ($local === '') return $local;
    return strlen($local) === 16 ? $local . ':00' : $local;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_verify()) {
    $message = 'csrf_error';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $p = $_POST;

    $newData = $data;

    // Campanha
    $newData['campaign']['title']         = trim($p['campaign']['title'] ?? $data['campaign']['title']);
    $newData['campaign']['series_name']   = trim($p['campaign']['series_name'] ?? $data['campaign']['series_name']);
    $newData['campaign']['org']           = trim($p['campaign']['org'] ?? $data['campaign']['org']);
    $newData['campaign']['edition']       = trim($p['campaign']['edition'] ?? $data['campaign']['edition']);
    $newData['campaign']['end_date']      = dt_iso($p['campaign']['end_date'] ?? $data['campaign']['end_date']);
    $newData['campaign']['last_update']   = dt_iso($p['campaign']['last_update'] ?? $data['campaign']['last_update']);
    $newData['campaign']['next_update']   = dt_iso($p['campaign']['next_update'] ?? $data['campaign']['next_update']);
    $newData['campaign']['podium_teaser'] = isset($p['campaign']['podium_teaser']);
    $newData['campaign']['logo_url']      = trim($p['campaign']['logo_url'] ?? '');

    // Meta
    $newData['meta']['goal_total'] = max(0, (int)($p['meta']['goal_total'] ?? 0));

    // Categorias
    $newCategories = [];
    foreach (($p['categories'] ?? []) as $c) {
        $name = trim($c['name'] ?? '');
        if ($name === '') continue;
        $newCategories[] = [
            'name'    => $name,
            'current' => max(0, (int)($c['current'] ?? 0)),
            'target'  => max(0, (int)($c['target'] ?? 0)),
        ];
    }
    if (!empty($newCategories)) $newData['categories'] = $newCategories;

    // Ranking
    $newRanking = [];
    foreach (($p['ranking'] ?? []) as $r) {
        $name = trim($r['name'] ?? '');
        if ($name === '') continue;
        $newRanking[] = [
            'name'    => $name,
            'current' => max(0, (int)($r['current'] ?? 0)),
            'target'  => max(0, (int)($r['target'] ?? 0)),
        ];
    }
    if (!empty($newRanking)) $newData['ranking'] = $newRanking;

    // Destaques
    foreach (['unidade_destaque', 'maior_evolucao', 'meta_batida'] as $key) {
        $newData['highlights'][$key]['title'] = trim($p['highlights'][$key]['title'] ?? '');
        $newData['highlights'][$key]['desc']  = trim($p['highlights'][$key]['desc'] ?? '');
    }
    $newData['highlights']['historia_semana']['quote']  = trim($p['highlights']['historia_semana']['quote'] ?? '');
    $newData['highlights']['historia_semana']['author'] = trim($p['highlights']['historia_semana']['author'] ?? '');
    $newData['highlights']['historia_semana']['role']   = trim($p['highlights']['historia_semana']['role'] ?? '');
    $newData['highlights']['historia_semana']['unit']   = trim($p['highlights']['historia_semana']['unit'] ?? '');

    // CTA
    $newData['cta']['heading']     = trim($p['cta']['heading'] ?? '');
    $newData['cta']['text']        = trim($p['cta']['text'] ?? '');
    $newData['cta']['button_text'] = trim($p['cta']['button_text'] ?? '');
    $newData['cta']['button_url']  = trim($p['cta']['button_url'] ?? '#');
    $newData['cta']['tagline']     = trim($p['cta']['tagline'] ?? '');
    $newData['cta']['qr_code_url'] = trim($p['cta']['qr_code_url'] ?? '');

    // Pop-up de unidades que bateram a meta
    $popupAtivo = isset($p['popup_ativo']);

    $idsSelecionados = $p['unidades'] ?? [];
    $mensagensPopup = $p['mensagens'] ?? [];

    if (!is_array($idsSelecionados)) {
        $idsSelecionados = [];
    }

    if (!is_array($mensagensPopup)) {
        $mensagensPopup = [];
    }

    // Índice seguro das unidades permitidas.
    $mapaUnidades = [];
    foreach ($unidadesDisponiveis as $unidade) {
        if (
            isset($unidade['id'], $unidade['nome']) &&
            is_string($unidade['id']) &&
            $unidade['id'] !== ''
        ) {
            $mapaUnidades[$unidade['id']] = [
                'id' => $unidade['id'],
                'nome' => (string)$unidade['nome'],
            ];
        }
    }

    $unidadesSelecionadas = [];
    $idsJaAdicionados = [];

    foreach (array_slice($idsSelecionados, 0, $limitePopups) as $idRecebido) {
        $id = trim((string)$idRecebido);

        if (
            $id === '' ||
            !isset($mapaUnidades[$id]) ||
            isset($idsJaAdicionados[$id])
        ) {
            continue;
        }

        $mensagemPopup = trim((string)($mensagensPopup[$id] ?? ''));
        $mensagemPopup = strip_tags($mensagemPopup);

        if (function_exists('mb_substr')) {
            $mensagemPopup = mb_substr($mensagemPopup, 0, 180, 'UTF-8');
        } else {
            $mensagemPopup = substr($mensagemPopup, 0, 180);
        }

        if ($mensagemPopup === '') {
            $mensagemPopup = 'Parabéns por bater a meta!';
        }

        $unidadesSelecionadas[] = [
            'id' => $mapaUnidades[$id]['id'],
            'nome' => $mapaUnidades[$id]['nome'],
            'mensagem' => $mensagemPopup,
        ];

        $idsJaAdicionados[$id] = true;
    }

    $newData['popup'] = [
        'popup_ativo' => $popupAtivo,
        'unidades_selecionadas' => $unidadesSelecionadas,
        'atualizado_em' => date('Y-m-d H:i:s'),
    ];

    if (save_data($newData)) {
        $message = 'success';
        $data = $newData;
    } else {
        $message = 'error';
    }
}

// garante 15 linhas de ranking no formulário (facilita adicionar novas unidades)
while (count($data['ranking']) < 15) {
    $data['ranking'][] = ['name' => '', 'current' => 0, 'target' => 0];
}

$popupAtual = isset($data['popup']) && is_array($data['popup'])
    ? $data['popup']
    : [
        'popup_ativo' => false,
        'unidades_selecionadas' => [],
        'atualizado_em' => null,
    ];

$selecionadasAtuais = [];

foreach (($popupAtual['unidades_selecionadas'] ?? []) as $unidade) {
    if (!is_array($unidade) || empty($unidade['id'])) {
        continue;
    }

    $selecionadasAtuais[(string)$unidade['id']] = $unidade;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Editar dados — Missão Maranhão</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@700;800&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
<link rel="stylesheet" href="assets/css/admin.css">
</head>
<body>

<div class="admin-topbar">
    <div class="wrap">
        <div class="title">🎬 Missão Maranhão — Painel de edição</div>
        <div class="links">
            <a href="index.php" target="_blank">Ver site ↗</a>
            <a href="logout.php">Sair</a>
        </div>
    </div>
</div>

<form class="admin-main" method="post">

    <?php if ($message === 'success'): ?>
        <div class="alert success">Dados salvos com sucesso. <a href="index.php" target="_blank">Ver painel atualizado ↗</a></div>
    <?php elseif ($message === 'error'): ?>
        <div class="alert error">Não foi possível salvar. Verifique se a pasta <code>data/</code> tem permissão de escrita (chmod 755 ou 775 no InfinityFree).</div>
    <?php elseif ($message === 'csrf_error'): ?>
        <div class="alert error">Sessão expirada ou formulário reenviado de forma inválida. Nada foi alterado — recarregue a página e tente novamente.</div>
    <?php endif; ?>

    <?= csrf_field() ?>

    <div class="card">
        <h2>Informações gerais</h2>
        <p class="card-hint">Título, prazos e textos que aparecem no topo do painel.</p>
        <div class="field-grid">
            <div class="field"><label>Título da campanha</label><input type="text" name="campaign[title]" value="<?= h($data['campaign']['title']) ?>"></div>
            <div class="field"><label>Nome da série</label><input type="text" name="campaign[series_name]" value="<?= h($data['campaign']['series_name']) ?>"></div>
            <div class="field"><label>Organização</label><input type="text" name="campaign[org]" value="<?= h($data['campaign']['org']) ?>"></div>
            <div class="field"><label>Edição</label><input type="text" name="campaign[edition]" value="<?= h($data['campaign']['edition']) ?>"></div>
            <div class="field"><label>URL da logo (Histórias de Quem Atende)</label><input type="text" name="campaign[logo_url]" value="<?= h($data['campaign']['logo_url'] ?? '') ?>" placeholder="https://..."></div>
        </div>
        <div class="field-grid cols-3">
            <div class="field"><label>Data de encerramento</label><input type="datetime-local" name="campaign[end_date]" value="<?= h(dt_local($data['campaign']['end_date'])) ?>"></div>
            <div class="field"><label>Última atualização</label><input type="datetime-local" name="campaign[last_update]" value="<?= h(dt_local($data['campaign']['last_update'])) ?>"></div>
            <div class="field"><label>Próxima atualização</label><input type="datetime-local" name="campaign[next_update]" value="<?= h(dt_local($data['campaign']['next_update'])) ?>"></div>
        </div>
        <label class="checkbox-field">
            <input type="checkbox" name="campaign[podium_teaser]" <?= !empty($data['campaign']['podium_teaser']) ? 'checked' : '' ?>>
            Mostrar selo "Em breve" no pódio (esconde os números até o prêmio ser revelado)
        </label>
    </div>

    <div class="card">
        <h2>Meta da campanha</h2>
        <p class="card-hint">As inscrições realizadas e unidades ativas são calculadas automaticamente a partir do ranking abaixo.</p>
        <div class="field-grid cols-3">
            <div class="field"><label>Meta estadual (total de histórias)</label><input type="number" min="0" name="meta[goal_total]" value="<?= (int)$data['meta']['goal_total'] ?>"></div>
        </div>
    </div>

    <div class="card">
        <h2>Progresso por categoria</h2>
        <p class="card-hint">Uma linha por categoria (Rede Própria, ADS, Orientação, Mercado, Roteiro, Territorial, Crédito e Finanças): histórias registradas (atual) e meta da categoria. A cor e o % são calculados automaticamente a partir desses dois números — atualize "Atual" manualmente conforme as histórias forem chegando.</p>
        <?php foreach ($data['categories'] as $i => $c): ?>
        <div class="rank-repeat-row">
            <div class="idx"><?= $i + 1 ?></div>
            <div class="field"><label>Categoria</label><input type="text" name="categories[<?= $i ?>][name]" value="<?= h($c['name']) ?>"></div>
            <div class="field"><label>Atual</label><input type="number" min="0" name="categories[<?= $i ?>][current]" value="<?= (int)$c['current'] ?>"></div>
            <div class="field"><label>Meta</label><input type="number" min="0" name="categories[<?= $i ?>][target]" value="<?= (int)$c['target'] ?>"></div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="card">
        <h2>Ranking das unidades</h2>
        <p class="card-hint">Uma linha por regional: histórias registradas (atual) e meta (alvo). Deixe o nome em branco para não exibir a linha. O ranking, o pódio, o gráfico e a "reta final" são recalculados automaticamente.</p>
        <?php foreach ($data['ranking'] as $i => $r): ?>
        <div class="rank-repeat-row">
            <div class="idx"><?= $i + 1 ?></div>
            <div class="field"><label>Unidade</label><input type="text" name="ranking[<?= $i ?>][name]" value="<?= h($r['name']) ?>" placeholder="Ex: Regional Imperatriz"></div>
            <div class="field"><label>Atual</label><input type="number" min="0" name="ranking[<?= $i ?>][current]" value="<?= (int)$r['current'] ?>"></div>
            <div class="field"><label>Meta</label><input type="number" min="0" name="ranking[<?= $i ?>][target]" value="<?= (int)$r['target'] ?>"></div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="card">
        <h2>Destaques da semana</h2>
        <p class="card-hint">Os três cartões curtos e a história em destaque.</p>
        <div class="field-grid">
            <div class="field"><label>Unidade destaque — título</label><input type="text" name="highlights[unidade_destaque][title]" value="<?= h($data['highlights']['unidade_destaque']['title']) ?>"></div>
            <div class="field"><label>Unidade destaque — descrição</label><input type="text" name="highlights[unidade_destaque][desc]" value="<?= h($data['highlights']['unidade_destaque']['desc']) ?>"></div>
            <div class="field"><label>Maior evolução — título</label><input type="text" name="highlights[maior_evolucao][title]" value="<?= h($data['highlights']['maior_evolucao']['title']) ?>"></div>
            <div class="field"><label>Maior evolução — descrição</label><input type="text" name="highlights[maior_evolucao][desc]" value="<?= h($data['highlights']['maior_evolucao']['desc']) ?>"></div>
            <div class="field"><label>Meta batida — título</label><input type="text" name="highlights[meta_batida][title]" value="<?= h($data['highlights']['meta_batida']['title']) ?>"></div>
            <div class="field"><label>Meta batida — descrição</label><input type="text" name="highlights[meta_batida][desc]" value="<?= h($data['highlights']['meta_batida']['desc']) ?>"></div>
        </div>
        <div class="field"><label>História da semana — depoimento</label><textarea name="highlights[historia_semana][quote]"><?= h($data['highlights']['historia_semana']['quote']) ?></textarea></div>
        <div class="field-grid cols-3">
            <div class="field"><label>Autor(a)</label><input type="text" name="highlights[historia_semana][author]" value="<?= h($data['highlights']['historia_semana']['author']) ?>"></div>
            <div class="field"><label>Função</label><input type="text" name="highlights[historia_semana][role]" value="<?= h($data['highlights']['historia_semana']['role']) ?>"></div>
            <div class="field"><label>Unidade</label><input type="text" name="highlights[historia_semana][unit]" value="<?= h($data['highlights']['historia_semana']['unit']) ?>"></div>
        </div>
    </div>

    <div class="card">
        <h2>Chamada final (banner)</h2>
        <p class="card-hint">O banner azul no fim da página, com o botão de cadastro.</p>
        <div class="field-grid">
            <div class="field"><label>Título</label><input type="text" name="cta[heading]" value="<?= h($data['cta']['heading']) ?>"></div>
            <div class="field"><label>Frase de efeito</label><input type="text" name="cta[tagline]" value="<?= h($data['cta']['tagline']) ?>"></div>
            <div class="field"><label>Texto do botão</label><input type="text" name="cta[button_text]" value="<?= h($data['cta']['button_text']) ?>"></div>
            <div class="field"><label>Link do botão</label><input type="text" name="cta[button_url]" value="<?= h($data['cta']['button_url']) ?>"></div>
            <div class="field"><label>URL da imagem do QR Code (opcional — deixe em branco para mostrar o espaço reservado)</label><input type="text" name="cta[qr_code_url]" value="<?= h($data['cta']['qr_code_url'] ?? '') ?>" placeholder="https://..."></div>
        </div>
        <div class="field"><label>Texto de apoio</label><textarea name="cta[text]"><?= h($data['cta']['text']) ?></textarea></div>
    </div>


    <div class="card" id="popup-config">
        <h2>Pop-up de metas</h2>
        <p class="card-hint">
            Ative o destaque da página inicial e escolha até <?= $limitePopups ?> unidades para o carrossel.
        </p>

        <label class="checkbox-field" style="margin-bottom:18px;">
            <input
                type="checkbox"
                name="popup_ativo"
                value="1"
                <?= !empty($popupAtual['popup_ativo']) ? 'checked' : '' ?>
            >
            Exibir pop-up na página inicial
        </label>

        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px;">
            <strong>Unidades que bateram a meta</strong>
            <span id="contador-selecionadas" style="font-size:12px;font-weight:800;">0/<?= $limitePopups ?></span>
        </div>

        <div class="popup-admin-units">
            <?php foreach ($unidadesDisponiveis as $unidade): ?>
                <?php
                    $id = (string)($unidade['id'] ?? '');
                    $nome = (string)($unidade['nome'] ?? '');
                    $selecionada = isset($selecionadasAtuais[$id]);
                    $mensagemAtual = $selecionada
                        ? (string)($selecionadasAtuais[$id]['mensagem'] ?? '')
                        : '';
                ?>

                <div class="popup-admin-unit" data-popup-unit="<?= h($id) ?>" style="padding:14px 0;border-top:1px solid rgba(0,0,0,.08);">
                    <label class="checkbox-field">
                        <input
                            type="checkbox"
                            class="unidade-checkbox"
                            name="unidades[]"
                            value="<?= h($id) ?>"
                            data-unidade="<?= h($id) ?>"
                            <?= $selecionada ? 'checked' : '' ?>
                        >
                        <?= h($nome) ?>
                    </label>

                    <div
                        class="popup-message-field field"
                        data-message-wrapper="<?= h($id) ?>"
                        <?= !$selecionada ? 'hidden' : '' ?>
                        style="margin-top:10px;"
                    >
                        <label for="mensagem-<?= h($id) ?>">Mensagem personalizada</label>
                        <input
                            type="text"
                            id="mensagem-<?= h($id) ?>"
                            name="mensagens[<?= h($id) ?>]"
                            maxlength="180"
                            placeholder="Ex.: Parabéns! Vocês alcançaram 120% da meta!"
                            value="<?= h($mensagemAtual) ?>"
                        >
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($popupAtual['atualizado_em'])): ?>
            <p class="card-hint" style="margin-top:14px;">
                Última atualização do pop-up: <?= h((string)$popupAtual['atualizado_em']) ?>
            </p>
        <?php endif; ?>
    </div>

    <div class="save-bar">
        <span style="font-size:12px; color:var(--muted);">As alterações valem para todos os visitantes assim que salvas.</span>
        <button type="submit" class="btn-save">Salvar alterações</button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const limitePopups = <?= json_encode($limitePopups) ?>;
    const checkboxes = Array.from(document.querySelectorAll('.unidade-checkbox'));
    const contador = document.getElementById('contador-selecionadas');

    if (!checkboxes.length || !contador) {
        return;
    }

    function atualizarPopupAdmin() {
        const selecionadas = checkboxes.filter(function (checkbox) {
            return checkbox.checked;
        });

        contador.textContent = selecionadas.length + '/' + limitePopups;

        checkboxes.forEach(function (checkbox) {
            const id = checkbox.dataset.unidade;
            const campoMensagem = document.querySelector(
                '[data-message-wrapper="' + id + '"]'
            );

            if (campoMensagem) {
                campoMensagem.hidden = !checkbox.checked;
            }

            checkbox.disabled = selecionadas.length >= limitePopups && !checkbox.checked;
        });
    }

    checkboxes.forEach(function (checkbox) {
        checkbox.addEventListener('change', function () {
            const quantidade = checkboxes.filter(function (item) {
                return item.checked;
            }).length;

            if (quantidade > limitePopups) {
                checkbox.checked = false;
                alert('Você pode selecionar no máximo ' + limitePopups + ' unidades.');
            }

            atualizarPopupAdmin();
        });
    });

    atualizarPopupAdmin();
});
</script>

</body>
</html>
