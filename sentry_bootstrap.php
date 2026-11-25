<?php

declare(strict_types=1);

use Sentry\Dsn;
use Sentry\Event;
use Sentry\Integration\ErrorListenerIntegration;
use Sentry\Integration\ExceptionListenerIntegration;
use Sentry\Integration\FatalErrorListenerIntegration;
use Sentry\SentrySdk;
use Sentry\Tracing\SpanStatus;
use Sentry\Tracing\TransactionContext;

function report_application_exception(Throwable $exception): void
{
    if (class_exists(SentrySdk::class) && SentrySdk::getCurrentHub()->getClient() !== null) {
        \Sentry\captureException($exception);
        \Sentry\logger()->warn('Handled application exception', [], ['exception.type' => $exception::class]);
    }
}

$appSentryDsn = getenv('SENTRY_DSN');
if ($appSentryDsn === false || trim($appSentryDsn) === '') {
    return;
}

if (!function_exists('Sentry\\init')) {
    error_log('Sentry is configured but the PHP SDK is missing. Run composer install.');
    return;
}

try {
    $appSentryEnvironment = getenv('SENTRY_ENVIRONMENT') ?: 'production';
    \Sentry\init([
        'dsn' => Dsn::createFromString(trim($appSentryDsn)),
        'environment' => $appSentryEnvironment,
        'release' => getenv('SENTRY_RELEASE') ?: null,
        'default_integrations' => false,
        'integrations' => [
            new ErrorListenerIntegration(),
            new ExceptionListenerIntegration(),
            new FatalErrorListenerIntegration(),
        ],
        'send_default_pii' => false,
        'enable_logs' => true,
        'traces_sample_rate' => $appSentryEnvironment === 'local' ? 1.0 : 0.1,
        'context_lines' => 0,
        'http_connect_timeout' => 1,
        'http_timeout' => 2,
        'in_app_include' => [__DIR__],
        'in_app_exclude' => [__DIR__ . '/vendor'],
        'before_send' => static function (Event $event): Event {
            // Exception messages and arguments can contain SQL values, credentials, or enrollment data.
            foreach ($event->getExceptions() as $exception) {
                $exception->setValue('[redacted]');
                foreach ($exception->getStacktrace()?->getFrames() ?? [] as $frame) {
                    $frame->setVars([]);
                }
            }

            return $event;
        },
    ]);

    if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])) {
        $transaction = \Sentry\startTransaction(
            TransactionContext::make()
                ->setName(basename($_SERVER['SCRIPT_FILENAME']))
                ->setOp('http.server')
        );
        SentrySdk::getCurrentHub()->setSpan($transaction);
        register_shutdown_function(static function () use ($transaction): void {
            $transaction->setStatus(SpanStatus::createFromHttpStatusCode(http_response_code() ?: 200));
            $transaction->finish();
        });
    }
    register_shutdown_function(static function (): void {
        \Sentry\logger()->flush();
    });
} catch (Throwable) {
    error_log('Unable to initialize Sentry. Check the PHP SDK and SENTRY_DSN configuration.');
}
