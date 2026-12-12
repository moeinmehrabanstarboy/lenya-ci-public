<?php

namespace App\Ai\Actions;

use Illuminate\Auth\Access\AuthorizationException;

final class ToolRiskPolicy
{
    /**
     * Only low- and medium-risk tools may cross the approval/execution boundary.
     *
     * Missing, malformed and unknown risk values fail closed as high risk.
     *
     * @param  array<string, mixed>  $definition
     */
    public static function assertApprovalAllowed(array $definition): void
    {
        $risk = $definition['risk'] ?? 'high';

        if (! is_string($risk) || ! in_array(strtolower(trim($risk)), ['low', 'medium'], true)) {
            throw new AuthorizationException(
                'This action requires a stronger authorization flow that is not enabled for this tool.',
            );
        }
    }
}
