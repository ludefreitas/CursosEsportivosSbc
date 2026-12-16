<?php
namespace App\Services;

use RuntimeException;

final class DocumentUploadService
{
    public const LOCAL_FILE_GUIDANCE = 'Baixe o arquivo e salve-o no dispositivo (por exemplo, na pasta Downloads) antes de enviar. Não selecione um arquivo disponível somente na nuvem, como Google Drive, iCloud ou OneDrive.';

    public static function assertRequestSize(): void
    {
        $limit = trim((string) ini_get('post_max_size'));
        if (!preg_match('/^(\d+(?:\.\d+)?)\s*([KMG]?)$/i', $limit, $match)) return;
        $factor = ['' => 1, 'K' => 1024, 'M' => 1048576, 'G' => 1073741824][strtoupper($match[2] ?? '')];
        $bytes = (float) $match[1] * $factor;
        if ($bytes > 0 && (float) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $bytes) {
            throw new RuntimeException('O tamanho total do envio excedeu o limite do servidor. Reduza o tamanho ou a quantidade de arquivos. ' . self::LOCAL_FILE_GUIDANCE);
        }
    }

    public static function errorMessage(int $error): string
    {
        $reason = match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'O arquivo excedeu o tamanho permitido pelo servidor.',
            UPLOAD_ERR_PARTIAL => 'O envio do arquivo foi interrompido e o documento não chegou completo.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'O servidor não conseguiu armazenar o arquivo temporário. Tente novamente mais tarde.',
            UPLOAD_ERR_EXTENSION => 'O servidor interrompeu o recebimento do arquivo.',
            default => 'Não foi possível receber o arquivo completo.',
        };
        return $reason . ' ' . self::LOCAL_FILE_GUIDANCE;
    }

    public static function assertReceived(array $file, string $requiredMessage): void
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) throw new RuntimeException($requiredMessage);
        if ($error !== UPLOAD_ERR_OK) throw new RuntimeException(self::errorMessage($error));
        $tmp = $file['tmp_name'] ?? '';
        if (!is_string($tmp) || $tmp === '' || !is_uploaded_file($tmp) || !is_readable($tmp) || filesize($tmp) < 1) {
            throw new RuntimeException('O arquivo não foi recebido ou não pôde ser lido. ' . self::LOCAL_FILE_GUIDANCE);
        }
    }
}
