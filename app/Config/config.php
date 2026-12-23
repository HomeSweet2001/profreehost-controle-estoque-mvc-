<?php
/**
 * Configurações gerais da aplicação.
 *
 * Cada valor pode vir de uma VARIÁVEL DE AMBIENTE (ex.: Render) ou do arquivo
 * app/Config/config.local.php (hospedagem compartilhada, ex.: ProFreeHost).
 * Sem nenhum dos dois, valem os padrões abaixo (ideais para o XAMPP local).
 */

if (!function_exists('env_valor')) {
    /**
     * Lê uma configuração, nesta ordem de prioridade:
     *   1. variável de ambiente (Render/Docker);
     *   2. arquivo app/Config/config.local.php (hospedagem compartilhada, sem variáveis de ambiente);
     *   3. o valor padrão informado (XAMPP).
     */
    function env_valor(string $chave, string $padrao = ''): string
    {
        static $local = null;

        if ($local === null) {
            $arquivo = __DIR__ . '/config.local.php';
            $local   = is_file($arquivo) ? (array) require $arquivo : [];
        }

        $valor = getenv($chave);
        if ($valor !== false && $valor !== '') {
            return (string) $valor;
        }

        if (isset($local[$chave]) && $local[$chave] !== '') {
            return (string) $local[$chave];
        }

        return $padrao;
    }
}

// ---------------------------------------------------------------------------
// Modo de depuração (mostra erros na tela). No deploy, deixe APP_DEBUG=0.
// ---------------------------------------------------------------------------
define('APP_DEBUG', filter_var(env_valor('APP_DEBUG', '1'), FILTER_VALIDATE_BOOLEAN));

// ---------------------------------------------------------------------------
// Banco de dados (string de conexão)
// ---------------------------------------------------------------------------
define('DB_HOST', env_valor('DB_HOST', 'localhost'));            // Host do MySQL
define('DB_PORT', env_valor('DB_PORT', '3306'));                 // Porta do MySQL
define('DB_NAME', env_valor('DB_NAME', 'controle_estoque'));     // Banco criado pelo database/data.sql
define('DB_USER', env_valor('DB_USER', 'root'));                 // Usuário do MySQL
define('DB_PASS', env_valor('DB_PASSWORD', env_valor('DB_PASS', ''))); // Senha (XAMPP: vazia)
define('DB_CHARSET', 'utf8mb4');                                 // Codificação (suporta acentuação)

// Fuso horário da conexão (afeta CURDATE() usado nos filtros de validade)
define('DB_TIMEZONE', env_valor('DB_TIMEZONE', '-03:00'));

// Conexão criptografada (necessária em alguns bancos gerenciados). DB_SSL=true para ligar.
define('DB_SSL', filter_var(env_valor('DB_SSL', '0'), FILTER_VALIDATE_BOOLEAN));

// ---------------------------------------------------------------------------
// Upload de imagens
// ---------------------------------------------------------------------------
// Diretório físico (no sistema de arquivos) onde as imagens são gravadas (modo local)
define('UPLOAD_DIR', dirname(__DIR__, 2) . '/uploads/');

// Caminho público usado nas tags <img> (modo local)
define('UPLOAD_URL', 'uploads/');

// Tamanho máximo aceito para cada imagem (2 MB)
define('TAMANHO_MAX_IMAGEM', 2 * 1024 * 1024);

// Cloudinary (produção). Formato: cloudinary://API_KEY:API_SECRET@CLOUD_NAME
// Se estiver vazio, as imagens são salvas em uploads/ (somente desenvolvimento).
define('CLOUDINARY_URL', env_valor('CLOUDINARY_URL', ''));
define('CLOUDINARY_FOLDER', env_valor('CLOUDINARY_FOLDER', 'controle-estoque'));
