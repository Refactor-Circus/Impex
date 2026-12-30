<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Domains\Channel\Support;

use Illuminate\Http\Request;
use RefactorCircus\Impex\Domains\Channel\Contracts\SignatureValidator;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;

/**
 * For a sender that cannot sign: the shared secret itself, in the channel's
 * `signature_header`.
 *
 * It proves who sent the request, not that the body arrived unchanged, so
 * prefer a validator that signs the body wherever the sender supports one.
 */
final class SharedSecretValidator implements SignatureValidator
{
    public function isValid(Request $request, ChannelConfig $config): bool
    {
        $provided = $request->header($config->signatureHeader);

        if (! is_string($provided) || $provided === '') {
            return false;
        }

        $valid = false;

        // Every secret is compared, so the time taken does not tell which one
        // matched. A channel with none accepts nothing.
        foreach ($config->secrets() as $secret) {
            $valid = hash_equals($secret, $provided) || $valid;
        }

        return $valid;
    }
}
