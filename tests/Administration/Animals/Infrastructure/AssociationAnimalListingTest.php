<?php

declare(strict_types=1);

namespace AnimalSociety\Tests\Administration\Animals\Infrastructure;

use AnimalSociety\Tests\CreatesApplication;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

final class AssociationAnimalListingTest extends TestCase
{
    use CreatesApplication;
    private const string PASSWORD = 'AnimalSocietyDemo123!';

    public static function shelters(): array
    {
        return [
            'first shelter' => ['a'],
            'second shelter' => ['b'],
        ];
    }

    #[DataProvider('shelters')]
    public function testEachShelterListsOnlyItsOwnAnimals(string $shelter): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:',
            'jwt.secret' => bin2hex(random_bytes(32)),
        ]);
        $this->artisan('migrate')->assertExitCode(0);

        $speciesId = (string) Str::uuid();
        $raceId = (string) Str::uuid();
        DB::table('animal_species')->insert([
            'id' => $speciesId,
            'name' => 'Dog',
        ]);
        DB::table('animal_races')->insert([
            'id' => $raceId,
            'species_id' => $speciesId,
            'name' => 'Mixed',
        ]);

        $animals = [
            'a' => $this->createShelter('a', 'Luna', $speciesId, $raceId),
            'b' => $this->createShelter('b', 'Nala', $speciesId, $raceId),
        ];
        $login = $this->postJson('/api/v1/users/login', [
            'email' => "shelter{$shelter}@example.com",
            'password' => self::PASSWORD,
        ])->assertOk();
        $token = $login->json('data.access_token.token');
        $this->assertIsString($token);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/animals/search/all')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $animals[$shelter]);
    }

    private function createShelter(string $key, string $animal, string $speciesId, string $raceId): string
    {
        $associationId = (string) Str::uuid();
        $email = "shelter{$key}@example.com";
        DB::table('associations')->insert([
            'id' => $associationId,
            'name' => "Shelter {$key}",
            'cif' => $key === 'a' ? 'G12345674' : 'G23456785',
            'city_id' => 1,
            'email' => $email,
            'active' => true,
        ]);
        DB::table('users')->insert([
            'id' => (string) Str::uuid(),
            'association_id' => $associationId,
            'name' => 'Test',
            'first_last_name' => 'Shelter',
            'second_last_name' => 'User',
            'email' => $email,
            'password' => Hash::make(self::PASSWORD),
            'role' => 'admin',
            'active' => true,
        ]);
        $animalId = (string) Str::uuid();
        DB::table('animals')->insert([
            'id' => $animalId,
            'association_id' => $associationId,
            'name' => $animal,
            'species_id' => $speciesId,
            'race_id' => $raceId,
            'age' => 3,
            'available' => true,
        ]);

        return $animalId;
    }
}
