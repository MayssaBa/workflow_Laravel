<?php

namespace App\Services\Assistant\Tools;

use App\Enums\RequestStatus;
use App\Models\InternalRequest;
use App\Models\User;

class GetOpenRequestsTool implements AssistantTool
{
    public function name(): string
    {
        return 'get_open_requests';
    }

    public function description(): string
    {
        return "Liste les demandes internes ouvertes visibles: admin toutes, manager/employé seulement celles qu'ils ont envoyées ou reçues.";
    }

    /**
     * @return array<string, mixed>
     */
    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => (object) [],
            'additionalProperties' => false,
        ];
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
    public function allowedRoles(): array
    {
        return ['admin', 'manager', 'employee'];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function run(User $user, array $arguments): array
    {
        $limit = (int) config('assistant.max_results', 10);

        $query = InternalRequest::query()
            ->with(['sender:id,name', 'recipient:id,name'])
            ->where('status', RequestStatus::OPEN->value)
            ->select(['id', 'subject', 'sender_id', 'recipient_id', 'status', 'created_at'])
            ->latest('id');

        if ($user->isAdmin()) {
            // Global access.
        } else {
            $query->where(function ($q) use ($user): void {
                $q->where('sender_id', $user->id)
                    ->orWhere('recipient_id', $user->id);
            });
        }

        $requests = $query->limit($limit + 1)->get();
        $truncated = $requests->count() > $limit;

        $rows = $requests->take($limit)->map(function (InternalRequest $request): array {
            $status = $request->status instanceof RequestStatus
                ? $request->status
                : RequestStatus::tryFrom((string) $request->status);

            return [
                'subject' => $request->subject,
                'from' => $request->sender?->name,
                'to' => $request->recipient?->name,
                'status' => $status?->label() ?? (string) $request->status,
                'created_at' => $request->created_at?->format('d/m/Y'),
            ];
        })->values()->all();

        return [
            'requests' => $rows,
            'count' => count($rows),
            'truncated' => $truncated,
        ];
    }
}
