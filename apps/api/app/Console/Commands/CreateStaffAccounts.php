<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role as PermissionRole;
use Throwable;

class CreateStaffAccounts extends Command
{
    protected $signature = 'staff:create {--domain= : Domaine des adresses e-mail des comptes}';

    protected $description = 'Créer 10 serveurs, 3 administrateurs et 3 caissiers sans modifier les comptes existants';

    public function handle(): int
    {
        if (config('sync.mode') === 'replica') {
            $this->error('Cette commande crée des comptes métier uniquement sur l’installation locale.');

            return self::FAILURE;
        }

        $domain = Str::lower(trim((string) $this->option('domain')));
        if ($domain === '' || Validator::make(['email' => 'caissier03@' . $domain], ['email' => ['required', 'email:rfc', 'max:255']])->fails()) {
            $this->error('Renseignez un domaine e-mail valide avec --domain=restaurant.fr.');

            return self::FAILURE;
        }

        foreach ([Role::Server, Role::Admin, Role::Cashier] as $role) {
            if (! PermissionRole::query()->where('name', $role->value)->where('guard_name', 'web')->exists()) {
                $this->error('Rôles manquants. Exécutez d’abord : php artisan db:seed --class=RoleSeeder --force');

                return self::FAILURE;
            }
        }

        $lock = Cache::store('file')->lock('staff:create', 600);
        if (! $lock->get()) {
            $this->error('Une création de comptes est déjà en cours. Réessayez après sa fin.');

            return self::FAILURE;
        }

        try {
            $accounts = $this->accounts($domain);
            $missing  = collect($accounts)->contains(fn (array $account): bool => $account['user'] === null);
            $password = null;

            if ($missing) {
                if (! $this->input->isInteractive()) {
                    $this->error('Lancez la commande dans un terminal interactif pour saisir le mot de passe initial.');

                    return self::FAILURE;
                }

                $password     = $this->secret('Mot de passe initial commun (8 caractères minimum)', false);
                $confirmation = $this->secret('Confirmez le mot de passe initial', false);
                $validation   = Validator::make(
                    ['password' => $password, 'password_confirmation' => $confirmation],
                    ['password' => ['required', 'string', 'min:8', 'confirmed']],
                );
                if ($validation->fails() || strlen((string) $password) > 72) {
                    $this->error('Mot de passe invalide : au moins 8 caractères, au plus 72 octets et confirmation identique.');

                    return self::FAILURE;
                }
            }

            $rows = DB::transaction(function () use ($domain, $password): array {
                $rows = [];
                foreach ($this->accounts($domain) as $account) {
                    $created = $account['user'] === null;
                    if ($created) {
                        if (! is_string($password)) {
                            throw new DomainException('La liste des comptes a changé. Relancez la commande.');
                        }

                        $user            = new User;
                        $user->username  = $account['username'];
                        $user->firstname = $account['firstname'];
                        $user->lastname  = $account['lastname'];
                        $user->email     = $account['email'];
                        $user->password  = Hash::make($password);
                        $user->active    = true;
                        $user->save();
                        $user->assignRole($account['role']);
                    }
                    $rows[] = [$account['username'], $account['email'], $account['role'], $created ? 'Créé' : 'Déjà existant'];
                }

                return $rows;
            });

            $this->table(['Identifiant', 'E-mail', 'Rôle', 'Résultat'], $rows);
            $created = collect($rows)->filter(fn (array $row): bool => $row[3] === 'Créé')->count();
            $this->info($created . ' compte(s) créé(s), ' . (16 - $created) . ' compte(s) conservé(s).');
            $this->comment('Les comptes existants, leurs mots de passe et leurs statuts sont inchangés.');
            $this->comment('Les nouveaux e-mails restent à vérifier. La double authentification e-mail reste applicable.');
            $this->comment('Personnalisez les coordonnées et faites changer le mot de passe initial depuis Mon compte.');

            return self::SUCCESS;
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Création interrompue : aucun nouveau compte conservé. Consultez les journaux puis réessayez.');

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }

    /** @return list<array{username: string, email: string, firstname: string, lastname: string, role: string, user: User|null}> */
    private function accounts(string $domain): array
    {
        $accounts = [];
        foreach ([[Role::Server, 10, 'Serveur'], [Role::Admin, 3, 'Administrateur'], [Role::Cashier, 3, 'Caissier']] as [$role, $count, $firstname]) {
            for ($number = 1; $number <= $count; $number++) {
                $lastname = sprintf('%02d', $number);
                $username = $role->value . $lastname;
                $email    = $username . '@' . $domain;
                $matches  = User::withTrashed()->with('roles')
                    ->whereRaw('LOWER(username) = ?', [$username])
                    ->orWhereRaw('LOWER(email) = ?', [$email])->get();
                $user = $matches->first();
                if ($matches->count() > 1 || ($user !== null && (
                    $user->trashed() || Str::lower($user->username) !== $username || Str::lower($user->email) !== $email
                    || $user->roles->count() !== 1 || $user->roles->first()->name !== $role->value
                    || $user->roles->first()->guard_name !== 'web'
                ))) {
                    throw new DomainException('Conflit pour ' . $username . ' : compte existant incompatible ou supprimé. Aucun compte modifié.');
                }

                $accounts[] = compact('username', 'email', 'firstname', 'lastname', 'user') + ['role' => $role->value];
            }
        }

        return $accounts;
    }
}
