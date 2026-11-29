<?php

namespace Otus\Autoservice\Debug;

use Bitrix\Main\Application;
use Bitrix\Main\Diag\ExceptionHandlerFormatter;
use Bitrix\Main\IO\Directory;
use Bitrix\Main\Text\Encoding;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/**
 * Автономный PSR-3 логгер модуля otus.autoservice.
 * Разделяет операционный трекинг и исключения в два отдельных файла внутри /local/logs/
 * с защитой кодировки UTF-8 BOM.
 */
class ModuleLogger extends AbstractLogger
{
    public const FILE_OPERATIONS = 'otus_autoservice_operations';
    public const FILE_EXCEPTIONS = 'otus_autoservice_exceptions';

    /**
     * Записывает сообщение в соответствии с уровнем логирования PSR-3.
     *
     * @param mixed $level Уровень важности из Psr\Log\LogLevel.
     * @param string|\Stringable $message Текст сообщения.
     * @param array<string, mixed> $context Дополнительные данные (массивы, ID сущностей).
     * @return void
     */
    public function log($level, string|\Stringable $message, array $context = array()): void
    {
        $levelStr = strtolower((string)$level);
        $errorLevels = array(
            LogLevel::ERROR,
            LogLevel::CRITICAL,
            LogLevel::ALERT,
            LogLevel::EMERGENCY,
        );

        $targetFile = in_array($levelStr, $errorLevels, true)
            ? self::FILE_EXCEPTIONS
            : self::FILE_OPERATIONS;

        $header = sprintf('[OTUS AUTOSERVICE][%s]', strtoupper($levelStr));
        $body = $this->normalizeUtf8((string)$message);

        if (!empty($context)) {
            $contextDump = $this->normalizeUtf8(print_r($context, true));
            $body .= PHP_EOL . 'Context:' . PHP_EOL . trim($contextDump);
        }

        $this->writeToFile($targetFile, $header . ' ' . $body);
    }

    /**
     * Форматирует и записывает перехваченное исключение в файл ошибок модуля.
     *
     * @param \Throwable $exception Объект исключения или ошибки.
     * @param array<string, mixed> $context Дополнительный контекст.
     * @return void
     */
    public function logException(\Throwable $exception, array $context = array()): void
    {
        $formatted = ExceptionHandlerFormatter::format($exception, false);
        $this->error($formatted, $context);
    }

    /**
     * Очищает указанный файл лога модуля с восстановлением защитной UTF-8 BOM маски.
     *
     * @param string $fileName Имя файла без расширения (.log).
     * @return void
     */
    public function clearLog(string $fileName = self::FILE_OPERATIONS): void
    {
        $filePath = $this->resolveLogFilePath($fileName);
        file_put_contents($filePath, "\xEF\xBB\xBF", LOCK_EX);
    }

    /**
     * Выполняет безопасную запись блока в файл с автосозданием папки и UTF-8 BOM.
     *
     * @param string $fileName Имя файла без расширения.
     * @param string $text Подготовленный текст записи.
     * @return void
     */
    private function writeToFile(string $fileName, string $text): void
    {
        $filePath = $this->resolveLogFilePath($fileName);

        if (!file_exists($filePath)) {
            file_put_contents($filePath, "\xEF\xBB\xBF", LOCK_EX);
        }

        $entry = date('Y-m-d H:i:s') . PHP_EOL
            . $text . PHP_EOL
            . '=====================' . PHP_EOL;

        file_put_contents($filePath, $entry, FILE_APPEND | LOCK_EX);
    }

    /**
     * Формирует полный путь к файлу в /local/logs/ и при необходимости создает директорию.
     *
     * @param string $fileName Имя файла без расширения.
     * @return string
     */
    private function resolveLogFilePath(string $fileName): string
    {
        $logDir = Application::getDocumentRoot() . '/local/logs';
        if (!Directory::isDirectoryExists($logDir)) {
            Directory::createDirectory($logDir);
        }

        return $logDir . '/' . $fileName . '.log';
    }

    /**
     * Гарантирует корректную кодировку UTF-8 для записи в лог.
     *
     * @param string $text Исходная строка.
     * @return string
     */
    private function normalizeUtf8(string $text): string
    {
        if (!Encoding::detectUtf8($text)) {
            return (string)Encoding::convertEncoding($text, 'Windows-1251', 'UTF-8');
        }

        return $text;
    }
}
