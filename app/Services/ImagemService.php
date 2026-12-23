<?php

namespace App\Services;

/**
 * Serviço responsável por validar, salvar e remover as imagens dos produtos.
 *
 * Dois modos de armazenamento:
 *  - NUVEM (produção): quando CLOUDINARY_URL está definida, a imagem é enviada ao
 *    Cloudinary e o banco guarda a URL completa (https://...).
 *  - LOCAL (desenvolvimento): sem CLOUDINARY_URL, grava na pasta uploads/.
 *
 * Em hospedagens gratuitas (Render) o disco é efêmero: arquivos gravados localmente
 * somem a cada reinício ou deploy. Por isso, em produção, usa-se a nuvem.
 */
class ImagemService
{
    /** Tipos MIME aceitos => extensão de destino. */
    private const TIPOS_PERMITIDOS = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
    ];

    /** Diretório físico onde as imagens são gravadas (modo local). */
    private string $diretorio;

    /** Credenciais do Cloudinary (null = modo local). */
    private ?array $cloudinary = null;

    /** True quando CLOUDINARY_URL foi informada, mas está mal formada. */
    private bool $nuvemInvalida = false;

    private string $pastaNuvem;

    public function __construct(?string $diretorio = null)
    {
        $this->diretorio  = $diretorio ?? UPLOAD_DIR;
        $this->pastaNuvem = defined('CLOUDINARY_FOLDER') ? CLOUDINARY_FOLDER : 'controle-estoque';

        $this->lerCredenciais();
    }

    /**
     * Interpreta CLOUDINARY_URL no formato cloudinary://API_KEY:API_SECRET@CLOUD_NAME
     */
    private function lerCredenciais(): void
    {
        $url = defined('CLOUDINARY_URL') ? trim((string) CLOUDINARY_URL) : '';

        if ($url === '') {
            return; // modo local
        }

        // A API Key do Cloudinary é numérica; isso também detecta o texto de exemplo
        // "<your_api_key>" copiado do painel sem ser substituído.
        if (
            !preg_match('#^cloudinary://([^:@/]+):([^@/]+)@([^/]+)$#', $url, $m)
            || !ctype_digit($m[1])
        ) {
            error_log('[uploads] CLOUDINARY_URL inválida: use cloudinary://API_KEY:API_SECRET@CLOUD_NAME (sem < >).');
            $this->nuvemInvalida = true;
            return;
        }

        $this->cloudinary = [
            'key'    => $m[1],
            'secret' => $m[2],
            'cloud'  => $m[3],
        ];
    }

    /**
     * Processa o arquivo enviado pelo formulário.
     *
     * @param array $arquivo Item de $_FILES (ex.: $_FILES['imagem']).
     * @return array{erro: ?string, arquivo: ?string}
     *         "arquivo" é o nome do arquivo salvo (local) ou a URL (nuvem),
     *         ou null se nenhum foi enviado.
     */
    public function salvar(array $arquivo): array
    {
        // Campo opcional: nenhum arquivo enviado
        if (!isset($arquivo['error']) || $arquivo['error'] === UPLOAD_ERR_NO_FILE) {
            return ['erro' => null, 'arquivo' => null];
        }

        if ($arquivo['error'] !== UPLOAD_ERR_OK) {
            return ['erro' => 'Ocorreu um erro ao enviar a imagem. Tente novamente.', 'arquivo' => null];
        }

        if ($arquivo['size'] > TAMANHO_MAX_IMAGEM) {
            return ['erro' => 'A imagem não pode ser maior que 2 MB.', 'arquivo' => null];
        }

        // Valida o tipo real do arquivo (não confia apenas na extensão)
        $info = @getimagesize($arquivo['tmp_name']);
        if ($info === false || !isset(self::TIPOS_PERMITIDOS[$info['mime']])) {
            return ['erro' => 'Formato inválido. Envie uma imagem PNG ou JPG.', 'arquivo' => null];
        }

        $extensao = self::TIPOS_PERMITIDOS[$info['mime']];
        $nomeBase = 'produto_' . date('YmdHis') . '_' . bin2hex(random_bytes(4));

        // ---- Modo nuvem -----------------------------------------------------
        if ($this->nuvemInvalida) {
            return ['erro' => 'O envio de imagens não está configurado corretamente (CLOUDINARY_URL).', 'arquivo' => null];
        }

        if ($this->cloudinary !== null) {
            return $this->enviarParaNuvem($arquivo['tmp_name'], $info['mime'], $nomeBase, $extensao);
        }

        // ---- Modo local -----------------------------------------------------
        $nomeArquivo = $nomeBase . '.' . $extensao;

        if (!is_dir($this->diretorio)) {
            mkdir($this->diretorio, 0777, true);
        }

        if (!move_uploaded_file($arquivo['tmp_name'], $this->diretorio . $nomeArquivo)) {
            return ['erro' => 'Não foi possível salvar a imagem no servidor.', 'arquivo' => null];
        }

        return ['erro' => null, 'arquivo' => $nomeArquivo];
    }

    /**
     * Remove uma imagem (da nuvem ou do disco).
     */
    public function remover(?string $nomeArquivo): void
    {
        if (empty($nomeArquivo)) {
            return;
        }

        // Imagem na nuvem: o banco guarda a URL completa
        if (preg_match('#^https?://#i', $nomeArquivo)) {
            $this->removerDaNuvem($nomeArquivo);
            return;
        }

        // Imagem local
        $caminho = $this->diretorio . basename($nomeArquivo);
        if (is_file($caminho)) {
            @unlink($caminho);
        }
    }

    // -----------------------------------------------------------------------
    // Cloudinary (API REST assinada, sem dependências externas)
    // -----------------------------------------------------------------------

    /**
     * Envia o arquivo ao Cloudinary e devolve a URL segura da imagem.
     *
     * @return array{erro: ?string, arquivo: ?string}
     */
    private function enviarParaNuvem(string $caminhoTemporario, string $mime, string $nomeBase, string $extensao): array
    {
        // Somente estes parâmetros entram na assinatura
        $parametros = [
            'folder'    => $this->pastaNuvem,
            'public_id' => $nomeBase,
            'timestamp' => time(),
        ];

        $campos = $parametros + [
            'api_key'   => $this->cloudinary['key'],
            'signature' => $this->assinar($parametros),
            'file'      => new \CURLFile($caminhoTemporario, $mime, $nomeBase . '.' . $extensao),
        ];

        $resposta = $this->chamarApi('image/upload', $campos);

        if ($resposta === null || empty($resposta['secure_url'])) {
            $detalhe = $resposta['error']['message'] ?? 'sem resposta do Cloudinary';
            error_log('[uploads] Falha ao enviar ao Cloudinary: ' . $detalhe);

            return ['erro' => 'Não foi possível enviar a imagem. Tente novamente.', 'arquivo' => null];
        }

        return ['erro' => null, 'arquivo' => (string) $resposta['secure_url']];
    }

    /**
     * Remove a imagem do Cloudinary a partir da URL guardada no banco.
     * Ex.: https://res.cloudinary.com/x/image/upload/v123/pasta/arquivo.jpg -> pasta/arquivo
     */
    private function removerDaNuvem(string $url): void
    {
        if ($this->cloudinary === null) {
            return;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || substr($host, -14) !== 'cloudinary.com') {
            return;
        }

        $caminho = (string) parse_url($url, PHP_URL_PATH);
        if (!preg_match('#/upload/(?:v\d+/)?(.+)\.[A-Za-z0-9]+$#', $caminho, $m)) {
            return;
        }

        $parametros = [
            'public_id' => rawurldecode($m[1]),
            'timestamp' => time(),
        ];

        $resposta = $this->chamarApi('image/destroy', $parametros + [
            'api_key'   => $this->cloudinary['key'],
            'signature' => $this->assinar($parametros),
        ]);

        if ($resposta === null) {
            error_log('[uploads] Não foi possível remover a imagem do Cloudinary: ' . $parametros['public_id']);
        }
    }

    /**
     * Assinatura exigida pelo Cloudinary: SHA-1 dos parâmetros em ordem alfabética
     * ("chave=valor&chave=valor") seguidos do API Secret.
     */
    private function assinar(array $parametros): string
    {
        ksort($parametros);

        $partes = [];
        foreach ($parametros as $chave => $valor) {
            $partes[] = $chave . '=' . $valor;
        }

        return sha1(implode('&', $partes) . $this->cloudinary['secret']);
    }

    /**
     * Faz uma chamada POST à API do Cloudinary e devolve o JSON decodificado.
     */
    private function chamarApi(string $caminho, array $campos): ?array
    {
        $url = 'https://api.cloudinary.com/v1_1/' . rawurlencode($this->cloudinary['cloud']) . '/' . $caminho;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $campos,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
        ]);

        $corpo = curl_exec($ch);

        if ($corpo === false) {
            error_log('[uploads] Erro de rede ao falar com o Cloudinary: ' . curl_error($ch));
            curl_close($ch);
            return null;
        }

        curl_close($ch);

        $json = json_decode((string) $corpo, true);

        return is_array($json) ? $json : null;
    }
}
