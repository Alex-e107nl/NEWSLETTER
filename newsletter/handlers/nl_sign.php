<?php
/**
 * Newsletter plugin - HMAC signing helper for secure links
 */

if (!defined('e107_INIT')) { exit; }

class nl_sign
{
    /**
     * Generate HMAC signature for data with expiry
     * 
     * @param string $data Data to sign (e.g. email, user_id)
     * @param int $expiry Unix timestamp when link expires (0 = no expiry)
     * @return string Signature hash
     */
    public static function sign($data, $expiry = 0)
    {
        $secret = defset('token_secret', '');
        if (empty($secret)) {
            // Fallback - shouldn't happen in production
            $secret = 'e107_default_secret_change_me';
        }
        
        $payload = $data;
        if ($expiry > 0) {
            $payload .= '|' . $expiry;
        }
        
        return hash_hmac('sha256', $payload, $secret);
    }

    /**
     * Verify signature and optionally check expiry
     * 
     * @param string $data Original data
     * @param string $signature Signature to verify
     * @param int $expiry Expiry timestamp (0 if none)
     * @return bool TRUE if valid
     */
    public static function verify($data, $signature, $expiry = 0)
    {
        $expected = self::sign($data, $expiry);
        
        // Check expiry first
        if ($expiry > 0 && time() > $expiry) {
            return false;
        }
        
        return hash_equals($expected, $signature);
    }

    /**
     * Create a signed URL parameter string
     * 
     * @param string $data Data to encode
     * @param int $ttl Time-to-live in seconds (0 = no expiry)
     * @return array ['d' => data, 'e' => expiry, 's' => signature]
     */
    public static function createToken($data, $ttl = 0)
    {
        $expiry = ($ttl > 0) ? time() + $ttl : 0;
        
        return [
            'd' => $data,
            'e' => $expiry,
            's' => self::sign($data, $expiry)
        ];
    }

    /**
     * Validate and extract data from token array
     * 
     * @param array $token Token from createToken()
     * @return string|false Data if valid, FALSE otherwise
     */
    public static function validateToken($token)
    {
        if (!is_array($token) || !isset($token['d'], $token['s'])) {
            return false;
        }
        
        $expiry = isset($token['e']) ? (int) $token['e'] : 0;
        
        if (self::verify($token['d'], $token['s'], $expiry)) {
            return $token['d'];
        }
        
        return false;
    }

    /**
     * Generate a random nonce for one-time use tokens
     * 
     * @param int $length Length of random string
     * @return string Random hex string
     */
    public static function nonce($length = 16)
    {
        return bin2hex(random_bytes($length));
    }
}