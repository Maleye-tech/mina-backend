<?php

namespace Modules\Users\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Auth\Enums\UserRole;

class RepairProfessionalRolesCommand extends Command
{
    protected $signature = 'mina:repair-professional-roles
                            {--apply : Applique la correction (sans cette option, la commande reste en dry-run)}';

    protected $description = 'Repère les comptes marqués professionnels sans aucun profil professionnel et les repasse en étudiants';

    public function handle(): int
    {
        $candidates = User::query()
            ->where('role', UserRole::Professional)
            ->whereDoesntHave('professionalProfile')
            ->whereDoesntHave('professionalCareProfile')
            ->orderBy('id')
            ->get();

        if ($candidates->isEmpty()) {
            $this->info('Aucun compte professionnel sans profil professionnel détecté.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'E-mail', 'Nom', 'Créé le'],
            $candidates->map(fn (User $user): array => [
                $user->id,
                $user->email,
                $user->name,
                $user->created_at?->toDateTimeString(),
            ])->all(),
        );

        if (! $this->option('apply')) {
            $this->warn(sprintf(
                '%d compte(s) seraient repassés en étudiant. Relancez avec --apply pour appliquer la correction.',
                $candidates->count(),
            ));

            return self::SUCCESS;
        }

        $corrected = DB::transaction(function () use ($candidates): int {
            foreach ($candidates as $user) {
                $user->update(['role' => UserRole::Student]);
            }

            return $candidates->count();
        });

        $this->info("{$corrected} compte(s) ont été repassés en étudiant.");

        return self::SUCCESS;
    }
}
