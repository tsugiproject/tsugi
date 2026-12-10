<?php

namespace Tsugi\Services\ExternalTools;

use \Tsugi\Util\LTI13;

/**
 * Current outbound launch provider for "remote Tsugi tool" forwarding.
 *
 * This preserves the existing JWT + callback launch shape used by ext/route.php
 * while giving us a clean seam for future outbound providers.
 */
class RemoteTsugiLaunchProvider implements ExternalLaunchProvider
{
    /**
     * Launch-row columns stored as BINARY(16). Callers see 32 hex characters.
     * The session row keeps the raw bytes. json_encode rejects them as malformed UTF-8.
     */
    private const GUID_FIELDS = array(
        'user_guid' => true,
        'for_user_guid' => true,
        'key_guid' => true,
        'context_guid' => true,
        'link_guid' => true,
    );

    /**
     * @inheritDoc
     */
    public function build(
        array $launch_data,
        string $launch_url,
        string $callback_endpoint,
        string $callback_token
    ): ExternalLaunchRequest {
        $jwt_claim = LTI13::base_jwt("iss", "subj");
        $jwt_claim["lti"] = self::jsonSafe($launch_data);
        $jwt_claim["callback"] = array(
            'endpoint' => $callback_endpoint,
            'token' => $callback_token,
        );

        return new ExternalLaunchRequest(
            $launch_url,
            $jwt_claim,
            strpos($launch_url, "debug=true") > 0,
            array('button' => "Go")
        );
    }

    /**
     * Copy a launch row into values JWT::encode can json_encode.
     *
     * Binary guid columns become lowercase hex. Any other string that is not
     * UTF-8 has its bad bytes replaced so one field cannot fatal the launch.
     *
     * @param mixed $value
     * @return mixed
     */
    private static function jsonSafe($value, ?string $key = null)
    {
        if ( is_array($value) ) {
            $out = array();
            foreach ( $value as $childKey => $child ) {
                $name = is_string($childKey) ? $childKey : null;
                $out[$childKey] = self::jsonSafe($child, $name);
            }
            return $out;
        }
        if ( ! is_string($value) ) {
            return $value;
        }
        if ( $key !== null && isset(self::GUID_FIELDS[$key]) ) {
            $hex = self::guidHex($value);
            if ( $hex !== null ) {
                return $hex;
            }
        }
        if ( mb_check_encoding($value, 'UTF-8') ) {
            return $value;
        }
        $encoded = json_encode(
            $value,
            JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if ( ! is_string($encoded) ) {
            return '';
        }
        $decoded = json_decode($encoded, true);
        return is_string($decoded) ? $decoded : '';
    }

    /**
     * BINARY(16) or an already-printable 32-hex string.
     */
    private static function guidHex(string $value): ?string
    {
        if ( strlen($value) === 16 ) {
            return bin2hex($value);
        }
        if ( preg_match('/^[0-9a-fA-F]{32}$/', $value) ) {
            return strtolower($value);
        }
        return null;
    }
}
