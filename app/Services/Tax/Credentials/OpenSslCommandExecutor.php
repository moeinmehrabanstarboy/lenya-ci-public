<?php

namespace App\Services\Tax\Credentials;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Executes OpenSSL without a shell. Inputs such as canonical invoice messages
 * are sent over stdin and are never placed in process arguments or temp files.
 */
class OpenSslCommandExecutor
{
    /**
     * @param  array<int, string>  $arguments
     */
    public function execute(array $arguments, ?string $input = null): string
    {
        if ($arguments === [] || ! is_string($arguments[0] ?? null) || trim($arguments[0]) === '') {
            throw new RuntimeException('A valid OpenSSL command is required.');
        }

        $configuration = config('tax.self_tsp.credentials.pkcs11.openssl_conf');
        if (! is_string($configuration) || $configuration === '' || ! is_file($configuration)) {
            throw new RuntimeException('The PKCS#11 OpenSSL configuration is not available.');
        }

        $timeout = max(1, min(60, (int) config('tax.self_tsp.credentials.pkcs11.timeout', 15)));
        $process = new Process(
            $arguments,
            base_path(),
            ['OPENSSL_CONF' => $configuration],
            $input,
            $timeout,
        );

        try {
            $process->run();
        } catch (\Throwable) {
            throw new RuntimeException('The secure OpenSSL operation could not be started.');
        }

        if (! $process->isSuccessful()) {
            // Do not surface stderr: provider diagnostics can contain key URI details.
            throw new RuntimeException('The secure OpenSSL operation failed.');
        }

        return $process->getOutput();
    }
}
