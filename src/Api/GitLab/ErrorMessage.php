<?php

declare(strict_types=1);

namespace mglaman\DrupalOrg\GitLab;

use GuzzleHttp\Exception\ClientException;

final class ErrorMessage
{
    /**
     * GitLab answers errors with {"message": ...} or, for token problems,
     * {"error": ..., "error_description": ...}.
     */
    public static function from(ClientException $e): string
    {
        $body = (string) $e->getResponse()->getBody();
        $data = json_decode($body, true);
        if (!is_array($data)) {
            return $body !== '' ? $body : $e->getResponse()->getReasonPhrase();
        }
        if (isset($data['error']) && is_string($data['error'])) {
            $description = isset($data['error_description']) && is_string($data['error_description'])
                ? ': ' . $data['error_description']
                : '';
            return $data['error'] . $description;
        }
        $message = $data['message'] ?? $body;
        return is_string($message) ? $message : (string) json_encode($message);
    }
}
