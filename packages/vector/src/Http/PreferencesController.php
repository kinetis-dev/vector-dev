<?php

declare(strict_types=1);

namespace Kinetis\Vector\Http;

use Kinetis\Http\Attributes\Get;
use Kinetis\Http\Attributes\Middleware;
use Kinetis\Http\Attributes\Put;
use Kinetis\Http\Attributes\RoutePrefix;
use Kinetis\Http\CurrentUserInterface;
use Kinetis\Validation\Exception\ValidationException;
use Kinetis\Vector\Store\PreferenceStore;
use Kinetis\Vector\Translation\VectorViolations;
use Psr\Http\Message\ServerRequestInterface;

/** Per-user UI preferences: column state per resource, density, theme. */
#[RoutePrefix('/vector')]
#[Middleware('@vector')]
final readonly class PreferencesController
{
    public function __construct(
        private PreferenceStore $preferences,
        private CurrentUserInterface $user,
        private \Kinetis\Vector\Translation\LocaleResolver $locales,
    ) {}

    /** @return array{data: array<string, mixed>} */
    #[Get('/preferences')]
    public function index(): array
    {
        return ['data' => $this->preferences->all((string) $this->user->id())];
    }

    /**
     * Merges the given keys; a null value removes a key.
     *
     * @return array{data: array<string, mixed>}
     */
    #[Put('/preferences')]
    public function put(ServerRequestInterface $request): array
    {
        $raw = (string) $request->getBody();

        try {
            $body = trim($raw) === '' ? [] : json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ValidationException::fromViolations([VectorViolations::of([], 'vector_invalid_json.request_body_not_valid')]);
        }

        if (!is_array($body) || array_is_list($body) && $body !== []) {
            throw ValidationException::fromViolations([VectorViolations::of([], 'vector_type_mismatch.request_body_object_preference')]);
        }

        $violations = [];

        foreach ($body as $key => $value) {
            if (!is_string($key) || preg_match('/^[a-z0-9][a-z0-9.\-_]{0,79}$/iD', $key) !== 1) {
                $violations[] = VectorViolations::of([(string) $key], 'vector_invalid_key.not_preference_key');
            } elseif (strlen(json_encode($value, JSON_THROW_ON_ERROR)) > PreferenceStore::MAX_VALUE_BYTES) {
                $violations[] = VectorViolations::of([$key], 'vector_too_large.most_16_kib');
            } elseif ($key === 'locale' && $value !== null && (!is_string($value) || \Kinetis\Vector\Translation\Locales::match($value, $this->locales->languages()) === null)) {
                // only a language the administrator has switched on: one switched off is not chosen, not even through the API
                $violations[] = VectorViolations::of([$key], 'vector_invalid_choice.not_language_on_offer', ['choices' => $this->locales->languages()]);
            }
        }

        if ($violations !== []) {
            throw ValidationException::fromViolations($violations);
        }

        /** @var array<string, mixed> $body */
        // the store checks the key cap where it writes
        $this->preferences->put((string) $this->user->id(), $body);

        return ['data' => $this->preferences->all((string) $this->user->id())];
    }
}
