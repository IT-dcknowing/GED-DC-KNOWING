<?php

namespace App\Services\Organisation;

use App\Enums\AuditEvent;
use App\Models\Client;
use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Gestion des clients (lot 2.1).
 *
 * C2 : le code est généré par le serveur, au format CLI-0001, avec une numérotation propre à chaque
 * compagnie (étape A). C4 : il n'est jamais modifié, même après radiation.
 */
class ClientService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FolderService $folders,
        private readonly ExerciseService $exercises,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Client
    {
        $client = DB::transaction(function () use ($data, $actor) {
            $companyId = (int) $actor->company_id;

            // Numérotation propre à chaque compagnie (étape A) : le verrou sur la compagnie
            // empêche deux créations simultanées d'obtenir le même code.
            Company::query()->whereKey($companyId)->lockForUpdate()->firstOrFail();

            $client = Client::create([
                ...$this->attributes($data),
                'company_id' => $companyId,
                'code' => $this->nextCode($companyId),
                'is_active' => true,
            ]);
            $client->forceFill(['created_by' => $actor->id])->save();

            $client->departments()->sync($this->departmentIds($data['department_ids'] ?? [], $actor));

            $folder = $this->folders->createForClient($client);

            $this->audit->log(AuditEvent::ClientCreated, true, details: [
                'client' => $client->auditReference(),
                'departments' => $client->departments()->orderBy('code')->pluck('code')->all(),
                'folder' => $folder->path,
            ], actor: $actor);

            // Q-10 : l'exercice de l'année en cours est ouvert avec le client.
            $this->exercises->open($client, (int) now()->year, $actor);

            return $client;
        });

        return $client->load(['departments', 'creator:id,name']);
    }

    /**
     * Départements de suivi (facultatifs depuis le 02/12/2026). Un client sans département est vu par
     * les comptes qui voient toute la compagnie et par les accès nominatifs ; un compte limité à son
     * département y rattache toujours le sien, pour ne pas perdre de vue le client qu'il enregistre.
     *
     * @param  array<int, int|string>|null  $ids
     * @return list<int>
     */
    private function departmentIds(?array $ids, User $actor): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids ?? [])));

        if ($ids === [] && $actor->hasDepartmentScope() && $actor->department_id !== null) {
            $ids = [(int) $actor->department_id];
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Client $client, array $data, User $actor): Client
    {
        $details = DB::transaction(function () use ($client, $data, $actor) {
            $client->refresh();
            $previousDepartments = $client->departments()->orderBy('code')->pluck('code')->all();

            $client->fill($this->attributes($data));
            $changes = collect($client->getDirty())
                ->mapWithKeys(fn ($value, $field) => [$field => ['from' => $client->getOriginal($field), 'to' => $value]])
                ->all();
            $client->save();

            $departmentChanges = null;

            if (array_key_exists('department_ids', $data)) {
                $client->departments()->sync($this->departmentIds($data['department_ids'] ?? [], $actor));
                $currentDepartments = $client->departments()->orderBy('code')->pluck('code')->all();

                if ($currentDepartments !== $previousDepartments) {
                    $departmentChanges = ['from' => $previousDepartments, 'to' => $currentDepartments];
                }
            }

            return $changes === [] && $departmentChanges === null
                ? []
                : ['client' => $client->auditReference(), 'changes' => $changes] + ($departmentChanges ? ['departments' => $departmentChanges] : []);
        });

        if ($details !== []) {
            $this->audit->log(AuditEvent::ClientUpdated, true, details: $details, actor: $actor);
        }

        return $client->load(['departments', 'creator:id,name']);
    }

    /**
     * Prochain code client de la compagnie : CLI-0001, CLI-0002… (C2, étape A).
     */
    private function nextCode(int $companyId): string
    {
        $last = Client::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $companyId)
            ->pluck('code')
            ->map(fn (string $code) => preg_match('/^CLI-(\d+)$/', $code, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        return 'CLI-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Champs modifiables d'un client. Le code, l'état et la radiation ne le sont pas ici.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return collect($data)
            ->only([
                'name', 'legal_form', 'sector', 'tax_regime', 'rccm', 'dfe',
                'address', 'phone', 'email', 'contact_name', 'started_on',
            ])
            ->all();
    }
}
