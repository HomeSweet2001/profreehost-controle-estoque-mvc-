<?php

namespace App\Config;

use PDO;
use PDOException;

/**
 * Camada de acesso ao banco de dados.
 *
 * Implementa o padrão Singleton: garante uma única conexão PDO
 * compartilhada por toda a aplicação.
 */
class Database
{
    private static ?PDO $conexao = null;

    /** Impede a instanciação direta da classe. */
    private function __construct()
    {
    }

    /**
     * Retorna a conexão PDO (criando-a na primeira chamada).
     */
    public static function conexao(): PDO
    {
        if (self::$conexao === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                DB_HOST,
                DB_PORT,
                DB_NAME,
                DB_CHARSET
            );

            $opcoes = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];

            // Fuso horário da sessão (mantém CURDATE() coerente com o horário do Brasil)
            $fuso = preg_match('/^[+-]\d{2}:\d{2}$/', DB_TIMEZONE) ? DB_TIMEZONE : '-03:00';
            $opcoes[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET time_zone = '" . $fuso . "'";

            // Conexão criptografada, validando o certificado com as autoridades do sistema
            if (DB_SSL) {
                $opcoes[PDO::MYSQL_ATTR_SSL_CA] = '/etc/ssl/certs/ca-certificates.crt';
            }

            try {
                self::$conexao = new PDO($dsn, DB_USER, DB_PASS, $opcoes);
            } catch (PDOException $e) {
                // O detalhe técnico vai para o log (aparece nos Logs do Render)
                error_log('[banco] Falha na conexão: ' . $e->getMessage());

                http_response_code(500);

                $mensagem = 'Não foi possível conectar ao banco de dados.';
                if (APP_DEBUG) {
                    $mensagem .= ' Verifique se o MySQL está ativo e se o script do banco foi importado.' .
                        ' Detalhe técnico: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
                }

                die($mensagem);
            }
        }

        return self::$conexao;
    }
}
