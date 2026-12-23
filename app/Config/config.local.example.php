<?php
/**
 * Configuração para HOSPEDAGEM COMPARTILHADA (ProFreeHost, InfinityFree, etc.),
 * onde não é possível definir variáveis de ambiente.
 *
 * COMO USAR:
 *   1. Copie este arquivo para  config.local.php  (mesma pasta).
 *   2. Preencha com os dados do painel da hospedagem.
 *   3. Envie o config.local.php por FTP. Ele NÃO deve ir para o GitHub.
 *
 * A pasta app/ é bloqueada pelo .htaccess, então o arquivo não pode ser baixado pelo navegador.
 */
return [
    // Dados do MySQL (painel da hospedagem -> MySQL Databases). O host NÃO é "localhost".
    'DB_HOST'     => 'sqlXXX.exemplo.com',
    'DB_PORT'     => '3306',
    'DB_NAME'     => 'nome_completo_do_banco',
    'DB_USER'     => 'usuario_completo_do_banco',
    'DB_PASSWORD' => 'senha_do_banco',

    // Em produção, erros não aparecem na tela. Troque para '1' apenas para depurar.
    'APP_DEBUG'   => '0',

    // Imagens: deixe CLOUDINARY_URL vazio para gravar na pasta uploads/ (disco da hospedagem).
    // 'CLOUDINARY_URL' => 'cloudinary://API_KEY:API_SECRET@CLOUD_NAME',
];
