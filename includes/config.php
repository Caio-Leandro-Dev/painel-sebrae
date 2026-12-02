<?php
/**
 * Configuração do painel administrativo.
 *
 * IMPORTANTE: troque o usuário abaixo e gere seu próprio hash de senha
 * antes de publicar. A senha NÃO fica em texto puro — em vez disso,
 * guardamos um "hash" (uma versão embaralhada, irreversível, dela).
 *
 * Como gerar seu hash:
 *   1. Suba o arquivo gerar-senha.php (na raiz do site) para o servidor.
 *   2. Acesse-o pelo navegador, digite a senha desejada e copie o hash gerado.
 *   3. Cole o hash abaixo, em ADMIN_PASS_HASH (troque o valor entre aspas).
 *   4. Apague gerar-senha.php do servidor — ele não deve ficar publicado.
 */

define('ADMIN_USER', 'ADMIN');
define('ADMIN_PASS_HASH', '$2y$10$7Fafy0Srk3iW5CBmq1j2a.hgrVb3AHiT78M0jJZ0VUPKzJ8xdQmn6'); // hash de exemplo para "TROQUE_ESTA_SENHA" — troque antes de publicar

session_start();
