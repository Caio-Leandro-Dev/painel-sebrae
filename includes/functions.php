<?php
/**
 * Missão Maranhão — funções compartilhadas
 * Lê/grava data/data.json e calcula todos os valores derivados
 * (percentuais, pódio, reta final, ranking) a partir dele.
 */

define('DATA_FILE', __DIR__ . '/../data/data.json');

// Alguns hospedeiros compartilhados não têm a extensão mbstring ativada.
// Estes pequenos substitutos evitam erro fatal e continuam corretos com acentos.
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $s): int {
        return count(preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $s, int $start, ?int $length = null): string {
        $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $slice = $length === null ? array_slice($chars, $start) : array_slice($chars, $start, $length);
        return implode('', $slice);
    }
}

function load_data(): array {
    if (!file_exists(DATA_FILE)) {
        die('Arquivo de dados não encontrado em data/data.json');
    }
    $json = file_get_contents(DATA_FILE);
    $data = json_decode($json, true);
    if (!is_array($data)) {
        die('Não foi possível ler data/data.json (JSON inválido).');
    }
    return $data;
}

function save_data(array $data): bool {
    $json = json_encode(
        $data,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    if ($json === false) {
        return false;
    }

    $dir = dirname(DATA_FILE);

    if (!is_dir($dir)) {
        if (!mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
    }

    $fp = fopen(DATA_FILE, 'c+');

    if ($fp === false) {
        return false;
    }

    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return false;
    }

    rewind($fp);

    if (!ftruncate($fp, 0)) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return false;
    }

    $written = fwrite($fp, $json);

    if ($written === false) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return false;
    }

    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    return true;
}

/** Formata "2026-08-28T00:00:00" -> "28 de agosto de 2026" (ou variações) */
function format_date_pt(string $iso, bool $with_time = false): string {
    $meses = [1=>'janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'];
    $ts = strtotime($iso);
    if ($ts === false) return $iso;
    $d = (int)date('j', $ts);
    $m = $meses[(int)date('n', $ts)];
    $y = date('Y', $ts);
    $out = "{$d} de {$m} de {$y}";
    if ($with_time) {
        $out .= ' às ' . date('H:i', $ts);
    }
    return $out;
}

function format_datetime_short(string $iso): string {
    $ts = strtotime($iso);
    if ($ts === false) return $iso;
    return date('d/m/Y', $ts) . ', ' . date('H:i', $ts);
}

/** Percentual de progresso, limitado (cap) a 100 opcionalmente */
function pct(int $current, int $target, bool $cap = false): float {
    if ($target <= 0) return 0.0;
    $p = ($current / $target) * 100;
    if ($cap) $p = min(100, $p);
    return $p;
}

/** Cor semântica do progresso: verde (meta batida), amarelo (em andamento), vermelho (atenção) */
function status_color(float $percent): string {
    if ($percent >= 90) return 'green';
    if ($percent >= 65) return 'yellow';
    return 'red';
}

function status_label(string $color): string {
    return match ($color) {
        'green' => 'Meta batida',
        'yellow' => 'Em andamento',
        default => 'Atenção',
    };
}

/** Remove linhas em branco e ordena pelo total de histórias, do maior para o menor */
function processed_ranking(array $ranking): array {
    $clean = array_values(array_filter($ranking, fn($r) => trim($r['name'] ?? '') !== ''));
    foreach ($clean as &$r) {
        $r['current'] = (int)($r['current'] ?? 0);
        $r['target']  = (int)($r['target'] ?? 0);
        $r['percent'] = round(pct($r['current'], $r['target']));
        $r['color']   = status_color($r['percent']);
    }
    unset($r);
    usort($clean, function ($a, $b) {
        $byCurrent = $b['current'] <=> $a['current'];
        if ($byCurrent !== 0) return $byCurrent;

        // Empates são resolvidos alfabeticamente, sem usar a porcentagem da meta.
        return strnatcasecmp($a['name'], $b['name']);
    });
    return $clean;
}

/** Remove categorias em branco e calcula percentual/cor, mantendo a ordem original (não ordena) */
function processed_categories(array $categories): array {
    $clean = array_values(array_filter($categories, fn($c) => trim($c['name'] ?? '') !== ''));
    foreach ($clean as &$c) {
        $c['current'] = (int)($c['current'] ?? 0);
        $c['target']  = (int)($c['target'] ?? 0);
        $c['percent'] = round(pct($c['current'], $c['target']));
        $c['color']   = status_color($c['percent']);
    }
    unset($c);
    return $clean;
}

/** Soma de histórias registradas em todas as unidades */
function total_registered(array $ranking): int {
    return array_sum(array_column($ranking, 'current'));
}

/**
 * Monta os segmentos (fatias) do gráfico circular de categorias.
 * Cada fatia é proporcional ao número de histórias registradas (current)
 * na categoria — não à porcentagem da meta. Retorna também o total geral
 * e a string pronta para usar num CSS conic-gradient().
 */
function category_donut(array $categories): array {
    // Paleta com 7 cores bem distintas entre si; se houver mais categorias
    // que cores, a paleta se repete.
    $palette = [
        'var(--blue-600)',
        'var(--gold)',
        'var(--red)',
        'var(--green)',
        'var(--blue-900)',
        'var(--gold-dark)',
        'var(--blue-500)',
    ];

    $total = array_sum(array_column($categories, 'current'));

    $segments = [];
    $cursor = 0.0;
    foreach ($categories as $i => $c) {
        $color = $palette[$i % count($palette)];
        $share = $total > 0 ? ($c['current'] / $total) * 100 : 0;
        $start = round($cursor, 3);
        $end   = round($cursor + $share, 3);
        $segments[] = [
            'name'    => $c['name'],
            'current' => $c['current'],
            'color'   => $color,
            'start'   => $start,
            'end'     => $end,
        ];
        $cursor += $share;
    }

    // String pronta para o conic-gradient (ignora fatias de largura 0).
    $stops = [];
    foreach ($segments as $seg) {
        if ($seg['end'] > $seg['start']) {
            $stops[] = "{$seg['color']} {$seg['start']}% {$seg['end']}%";
        }
    }
    $gradient = $stops ? implode(', ', $stops) : 'var(--line) 0% 100%';

    return [
        'segments' => $segments,
        'total'    => $total,
        'gradient' => $gradient,
    ];
}

/** Unidades com pelo menos 1 história registrada */
function active_units_count(array $ranking): int {
    return count(array_filter($ranking, fn($r) => $r['current'] > 0));
}

/** Top 3 do ranking (pódio) */
function podium(array $ranking): array {
    return array_slice($ranking, 0, 3);
}

/** Unidades a poucos passos da meta (faltam <= 2 histórias, ainda não bateram) */
function reta_final(array $ranking, int $max_items = 3, int $max_gap = 2): array {
    $candidates = array_filter($ranking, function ($r) use ($max_gap) {
        $falta = $r['target'] - $r['current'];
        return $falta > 0 && $falta <= $max_gap;
    });
    $candidates = array_map(function ($r) {
        $r['falta'] = $r['target'] - $r['current'];
        return $r;
    }, $candidates);
    usort($candidates, fn($a, $b) => $a['falta'] <=> $b['falta']);
    return array_slice(array_values($candidates), 0, $max_items);
}

/** Nome curto para caber nas colunas estreitas do gráfico de barras */
function short_label(string $name): string {
    $name = preg_replace('/^(Regional|Sede)\s+/u', '', trim($name));
    if (mb_strlen($name) <= 11) {
        return $name;
    }
    $words = preg_split('/\s+/u', $name);
    $stop = ['do', 'da', 'de', 'dos', 'das'];
    $significant = array_values(array_filter($words, fn($w) => !in_array(strtolower($w), $stop, true)));
    if (empty($significant)) $significant = $words;

    $first = $significant[0];
    $first = mb_strlen($first) > 6 ? mb_substr($first, 0, 6) . '.' : $first;

    $rest = '';
    foreach (array_slice($significant, 1) as $w) {
        $rest .= ' ' . mb_substr($w, 0, 1) . '.';
    }
    return trim($first . $rest);
}

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/**
 * Proteção CSRF (Cross-Site Request Forgery)
 * -------------------------------------------
 * Gera um token aleatório por sessão e exige que ele volte em todo POST.
 * Isso impede que um link/site malicioso consiga enviar formulários
 * (ex.: alterar dados do admin) em nome de um usuário já logado.
 */

/** Gera (ou reaproveita) o token CSRF da sessão atual */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Campo oculto pronto para inserir dentro de qualquer <form method="post"> */
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

/** Verifica se o token enviado no POST bate com o da sessão. Use no início do processamento de qualquer POST. */
function csrf_verify(): bool {
    $sent = $_POST['csrf_token'] ?? '';
    $real = $_SESSION['csrf_token'] ?? '';
    return $sent !== '' && $real !== '' && hash_equals($real, $sent);
}

/**
 * Limite de tentativas de login (proteção contra força bruta)
 * -------------------------------------------------------------
 * Guarda tentativas falhas por IP em data/login_attempts.json (mesma pasta
 * já protegida por data/.htaccess, então o arquivo não fica acessível pelo
 * navegador). Depois de LOGIN_MAX_ATTEMPTS erros dentro de LOGIN_WINDOW_SECONDS,
 * o IP fica bloqueado por LOGIN_LOCKOUT_SECONDS.
 *
 * Não é uma proteção perfeita (alguém pode trocar de IP), mas já impede
 * scripts simples de ficarem tentando senha atrás de senha sem limite.
 */
define('LOGIN_ATTEMPTS_FILE', __DIR__ . '/../data/login_attempts.json');
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_WINDOW_SECONDS', 900);   // 15 min — janela em que as tentativas contam
define('LOGIN_LOCKOUT_SECONDS', 600);  // 10 min — duração do bloqueio ao estourar o limite

/** IP do visitante atual (usado como chave para contar tentativas) */
function client_ip(): string {
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

function load_login_attempts(): array {
    if (!file_exists(LOGIN_ATTEMPTS_FILE)) return [];
    $json = file_get_contents(LOGIN_ATTEMPTS_FILE);
    $data = json_decode($json, true);
    return is_array($data) ? $data : [];
}

function save_login_attempts(array $data): void {
    file_put_contents(LOGIN_ATTEMPTS_FILE, json_encode($data), LOCK_EX);
}

/** Segundos restantes de bloqueio para este IP (0 = pode tentar normalmente) */
function login_lockout_remaining(string $ip): int {
    $entry = load_login_attempts()[$ip] ?? null;
    if (!$entry || empty($entry['locked_until'])) return 0;
    $remaining = $entry['locked_until'] - time();
    return $remaining > 0 ? $remaining : 0;
}

/** Registra uma tentativa de login falha; bloqueia o IP se exceder o limite */
function register_failed_login(string $ip): void {
    $attempts = load_login_attempts();
    $now = time();
    $entry = $attempts[$ip] ?? ['count' => 0, 'first_attempt' => $now, 'locked_until' => 0];

    // janela expirou desde a primeira tentativa -> recomeça a contagem
    if ($now - $entry['first_attempt'] > LOGIN_WINDOW_SECONDS) {
        $entry = ['count' => 0, 'first_attempt' => $now, 'locked_until' => 0];
    }

    $entry['count']++;
    if ($entry['count'] >= LOGIN_MAX_ATTEMPTS) {
        $entry['locked_until'] = $now + LOGIN_LOCKOUT_SECONDS;
    }
    $attempts[$ip] = $entry;

    // limpa entradas antigas para o arquivo não crescer para sempre
    foreach ($attempts as $key => $e) {
        $expired = $now - $e['first_attempt'] > LOGIN_WINDOW_SECONDS;
        $unlocked = ($e['locked_until'] ?? 0) < $now;
        if ($expired && $unlocked) unset($attempts[$key]);
    }

    save_login_attempts($attempts);
}

/** Limpa o histórico de tentativas de um IP (chamar após login bem-sucedido) */
function reset_login_attempts(string $ip): void {
    $attempts = load_login_attempts();
    if (isset($attempts[$ip])) {
        unset($attempts[$ip]);
        save_login_attempts($attempts);
    }
}

/**
 * ============================================================
 * POP-UP DE METAS
 * ============================================================
 * As configurações do pop-up ficam dentro do MESMO data/data.json
 * usado pelo restante do painel, na chave "popup".
 *
 * Isso evita criar um segundo arquivo de dados e garante que
 * admin.php e index.php leiam a mesma fonte.
 */

if (!defined('POPUP_MAX_UNITS')) {
    define('POPUP_MAX_UNITS', 12);
}

/**
 * Gera um ID estável para uma unidade a partir do nome.
 */
function popup_unit_id(string $name): string {
    return 'unidade-' . substr(hash('sha256', trim($name)), 0, 12);
}

/**
 * Retorna as unidades disponíveis no pop-up.
 *
 * Prioridade:
 * 1. Usa os nomes já cadastrados no ranking do painel;
 * 2. Se o ranking estiver vazio, usa uma lista padrão.
 */
function getUnidadesDisponiveis(): array {
    $unidades = [];

    if (file_exists(DATA_FILE) && is_readable(DATA_FILE)) {
        $json = file_get_contents(DATA_FILE);
        $data = $json !== false ? json_decode($json, true) : null;

        if (is_array($data) && isset($data['ranking']) && is_array($data['ranking'])) {
            $nomesVistos = [];

            foreach ($data['ranking'] as $item) {
                $nome = trim((string)($item['name'] ?? ''));

                if ($nome === '' || isset($nomesVistos[$nome])) {
                    continue;
                }

                $unidades[] = [
                    'id' => popup_unit_id($nome),
                    'nome' => $nome,
                ];

                $nomesVistos[$nome] = true;
            }
        }
    }

    if (!empty($unidades)) {
        return $unidades;
    }

    // Fallback para primeira execução ou ranking ainda vazio.
    $padrao = [
        'Sebrae Centro',
        'Sebrae Zona Sul',
        'Sebrae Norte',
        'Sebrae Leste',
        'Sebrae Oeste',
    ];

    foreach ($padrao as $nome) {
        $unidades[] = [
            'id' => popup_unit_id($nome),
            'nome' => $nome,
        ];
    }

    return $unidades;
}

/**
 * Valida e normaliza as unidades recebidas pelo formulário.
 *
 * O texto é salvo sem HTML. A saída deve continuar sendo escapada
 * com h() no momento de renderizar.
 */
function validarSelecaoUnidades(array $selecionadas): array {
    $permitidas = [];

    foreach (getUnidadesDisponiveis() as $unidade) {
        if (!isset($unidade['id'], $unidade['nome'])) {
            continue;
        }

        $permitidas[(string)$unidade['id']] = [
            'id' => (string)$unidade['id'],
            'nome' => (string)$unidade['nome'],
        ];
    }

    $resultado = [];
    $idsUsados = [];

    foreach ($selecionadas as $item) {
        if (count($resultado) >= POPUP_MAX_UNITS) {
            break;
        }

        if (!is_array($item)) {
            continue;
        }

        $id = trim((string)($item['id'] ?? ''));

        if (
            $id === '' ||
            !isset($permitidas[$id]) ||
            isset($idsUsados[$id])
        ) {
            continue;
        }

        $mensagem = trim((string)($item['mensagem'] ?? ''));
        $mensagem = strip_tags($mensagem);
        $mensagem = mb_substr($mensagem, 0, 180);

        if ($mensagem === '') {
            $mensagem = 'Parabéns por bater a meta!';
        }

        $resultado[] = [
            'id' => $permitidas[$id]['id'],
            'nome' => $permitidas[$id]['nome'],
            'mensagem' => $mensagem,
        ];

        $idsUsados[$id] = true;
    }

    return $resultado;
}

/**
 * Lê somente a configuração do pop-up de dentro do data.json principal.
 */
function lerDadosPopup(): array {
    $padrao = [
        'popup_ativo' => false,
        'unidades_selecionadas' => [],
        'atualizado_em' => null,
    ];

    if (!file_exists(DATA_FILE) || !is_readable(DATA_FILE)) {
        return $padrao;
    }

    $json = file_get_contents(DATA_FILE);

    if ($json === false || trim($json) === '') {
        return $padrao;
    }

    $data = json_decode($json, true);

    if (!is_array($data)) {
        return $padrao;
    }

    $popup = isset($data['popup']) && is_array($data['popup'])
        ? $data['popup']
        : [];

    $selecionadas = isset($popup['unidades_selecionadas']) &&
                    is_array($popup['unidades_selecionadas'])
        ? array_slice($popup['unidades_selecionadas'], 0, POPUP_MAX_UNITS)
        : [];

    return [
        'popup_ativo' => !empty($popup['popup_ativo']),
        'unidades_selecionadas' => $selecionadas,
        'atualizado_em' => isset($popup['atualizado_em'])
            ? (string)$popup['atualizado_em']
            : null,
    ];
}

/**
 * Salva somente a configuração do pop-up sem apagar os demais
 * dados da campanha.
 */
function salvarDadosPopup(array $dados): bool {
    if (!file_exists(DATA_FILE) || !is_readable(DATA_FILE)) {
        return false;
    }

    $json = file_get_contents(DATA_FILE);

    if ($json === false) {
        return false;
    }

    $data = json_decode($json, true);

    if (!is_array($data)) {
        return false;
    }

    $selecionadas = isset($dados['unidades_selecionadas']) &&
                    is_array($dados['unidades_selecionadas'])
        ? validarSelecaoUnidades($dados['unidades_selecionadas'])
        : [];

    $data['popup'] = [
        'popup_ativo' => !empty($dados['popup_ativo']),
        'unidades_selecionadas' => $selecionadas,
        'atualizado_em' => date('Y-m-d H:i:s'),
    ];

    return save_data($data);
}
