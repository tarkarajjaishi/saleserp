<?php
namespace App\Traits;

trait ENVFilePutContent{

    public function dataWriteInENVFile($key, $value)
    {
        $path = app()->environmentFilePath();
        if ($key === 'VERSION') {
            $content = @file_get_contents($path);
            if ($content === false) throw new \RuntimeException('Cannot read the environment file to save the update version.');
            if (!is_string($value) || !preg_match('/^\d+(?:\.\d+){1,3}(?:-[a-zA-Z0-9.-]+)?$/D', $value)) {
                throw new \RuntimeException('Invalid update version.');
            }
            $updated = preg_match('/^VERSION=.*$/m', $content)
                ? preg_replace('/^VERSION=.*$/m', 'VERSION='.$value, $content)
                : rtrim($content, "\r\n").PHP_EOL.'VERSION='.$value.PHP_EOL;
            if (@file_put_contents($path, $updated, LOCK_EX) !== strlen($updated) || @file_get_contents($path) !== $updated) {
                throw new \RuntimeException('Cannot write and verify the update version in the environment file.');
            }
            return;
        }
        $content = file_get_contents($path);

        if ($key === 'DB_PASSWORD') {
            $value = '"' . $value . '"';
        }

        $pattern = "/^{$key}=.*$/m";
        $replace = $key . '=' . $value;

        $content = preg_replace($pattern, $replace, $content);

        file_put_contents($path, $content);
    }

}
