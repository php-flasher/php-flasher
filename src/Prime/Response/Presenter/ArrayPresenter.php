<?php

declare(strict_types=1);

namespace Flasher\Prime\Response\Presenter;

use Flasher\Prime\Response\Response;

/**
 * @phpstan-type ArrayPresenterType array{
 *      envelopes: array<array{
 *          title: string,
 *          message: string,
 *          type: string,
 *          options: array<string, mixed>,
 *          metadata: array<string, mixed>,
 *      }>,
 *      scripts: string[],
 *      styles: string[],
 *      options: array<string, array<string, mixed>>,
 *      context: array<string, mixed>,
 *  }
 */
final class ArrayPresenter implements PresenterInterface
{
    /**
     * @phpstan-return ArrayPresenterType
     */
    public function render(Response $response): array
    {
        $data = $response->toArray();

        // The application sends it as JSON, that holds no other text than UTF-8
        if (false === json_encode($data) && false !== $json = json_encode($data, \JSON_INVALID_UTF8_SUBSTITUTE)) {
            /** @var ArrayPresenterType $data */
            $data = json_decode($json, true);
        }

        return $data;
    }
}
