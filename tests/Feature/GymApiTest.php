<?php

namespace Tests\Feature;

use App\Models\Registration;
use App\Models\Training;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GymApiTest extends TestCase
{
    use RefreshDatabase;

    private function validTraining(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Jóga',
            'trainer' => 'Kiss Anna',
            'starts_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
            'duration' => 60,
            'price' => 2000,
        ], $overrides);
    }

    public function test_list_trainings_with_filters_sorting_and_paging(): void
    {
        Training::factory()->create(['name' => 'Jóga', 'price' => 1500]);
        Training::factory()->create(['name' => 'Spinning', 'price' => 3000]);
        Training::factory()->full()->create(['name' => 'Pilates', 'price' => 2000]);

        $this->getJson('/api/trainings')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/trainings?search=jó')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/trainings?max_price=2000')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/trainings?available=1')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/trainings?sort=-price')->assertOk()->assertJsonPath('data.0.name', 'Spinning');

        $this->getJson('/api/trainings?per_page=2&max_price=9999')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.per_page', 2);
    }

    public function test_list_validates_query_parameters(): void
    {
        $this->getJson('/api/trainings?sort=bad')->assertStatus(422);
        $this->getJson('/api/trainings?per_page=500')->assertStatus(422);
        $this->getJson('/api/trainings?date=nope')->assertStatus(422);
    }

    public function test_create_training_returns_201_and_default_free_spots(): void
    {
        $this->postJson('/api/trainings', $this->validTraining())
            ->assertCreated()
            ->assertJsonPath('data.free_spots', 0)
            ->assertJsonPath('data.full', true);
    }

    public function test_create_training_validation(): void
    {
        $this->postJson('/api/trainings', [])->assertStatus(422);

        $this->postJson('/api/trainings', $this->validTraining(['starts_at' => now()->subDay()->toDateTimeString()]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('starts_at');
    }

    public function test_show_training_includes_registrations(): void
    {
        $training = Training::factory()->create();
        Registration::factory()->create(['training_id' => $training->id]);

        $this->getJson("/api/trainings/{$training->id}")
            ->assertOk()
            ->assertJsonPath('data.registrations_count', 1)
            ->assertJsonCount(1, 'data.registrations');
    }

    public function test_partial_update_of_training(): void
    {
        $training = Training::factory()->create(['price' => 1500]);

        $this->patchJson("/api/trainings/{$training->id}", ['price' => 2500])
            ->assertOk()
            ->assertJsonPath('data.price', 2500);

        $this->patchJson("/api/trainings/{$training->id}", ['duration' => 5])->assertStatus(422);
    }

    public function test_unknown_id_returns_json_404(): void
    {
        $this->getJson('/api/trainings/9999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'The requested resource was not found.']);
    }

    public function test_delete_training(): void
    {
        $free = Training::factory()->create();
        $this->deleteJson("/api/trainings/{$free->id}")->assertNoContent();

        $used = Training::factory()->create();
        Registration::factory()->create(['training_id' => $used->id]);
        $this->deleteJson("/api/trainings/{$used->id}")->assertStatus(409);
    }

    public function test_registering_decreases_free_spots_and_cancelling_restores_them(): void
    {
        $training = Training::factory()->create(['free_spots' => 5, 'price' => 2000]);

        $response = $this->postJson('/api/registrations', [
            'training_id' => $training->id,
            'member_name' => 'Nagy Péter',
            'email' => 'peter@example.com',
            'persons' => 2,
        ])->assertCreated()
            ->assertJsonPath('data.total_price', 4000)
            ->assertJsonPath('data.training_name', $training->name);

        $this->assertSame(3, $training->fresh()->free_spots);

        $this->deleteJson('/api/registrations/'.$response->json('data.id'))->assertNoContent();

        $this->assertSame(5, $training->fresh()->free_spots);
        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_persons_defaults_to_one(): void
    {
        $training = Training::factory()->create(['free_spots' => 5]);

        $this->postJson('/api/registrations', [
            'training_id' => $training->id,
            'member_name' => 'Nagy Péter',
            'email' => 'peter@example.com',
        ])->assertCreated()->assertJsonPath('data.persons', 1);

        $this->assertSame(4, $training->fresh()->free_spots);
    }

    public function test_not_enough_free_spots_changes_nothing(): void
    {
        $training = Training::factory()->create(['free_spots' => 1]);

        $this->postJson('/api/registrations', [
            'training_id' => $training->id,
            'member_name' => 'Nagy Péter',
            'email' => 'peter@example.com',
            'persons' => 3,
        ])->assertStatus(422)
            ->assertJson([
                'message' => 'Not enough free spots (available: 1).',
                'errors' => ['persons' => ['Not enough free spots (available: 1).']],
            ]);

        $this->assertSame(1, $training->fresh()->free_spots);
        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_cannot_register_for_a_started_training(): void
    {
        $training = Training::factory()->past()->create(['free_spots' => 5]);

        $this->postJson('/api/registrations', [
            'training_id' => $training->id,
            'member_name' => 'Nagy Péter',
            'email' => 'peter@example.com',
        ])->assertStatus(422)->assertJsonValidationErrors('training_id');
    }

    public function test_update_registration_only_changes_name_and_email(): void
    {
        $training = Training::factory()->create();
        $other = Training::factory()->create();
        $registration = Registration::factory()->create(['training_id' => $training->id, 'persons' => 2]);

        $this->putJson("/api/registrations/{$registration->id}", [
            'member_name' => 'Új Név',
            'email' => 'uj@example.com',
            'persons' => 4,
            'training_id' => $other->id,
        ])->assertOk()->assertJsonPath('data.member_name', 'Új Név');

        $fresh = $registration->fresh();
        $this->assertSame(2, $fresh->persons);
        $this->assertSame($training->id, $fresh->training_id);
    }

    public function test_registration_lists_are_paginated(): void
    {
        $training = Training::factory()->create();
        Registration::factory()->count(3)->create(['training_id' => $training->id]);

        $this->getJson('/api/registrations')->assertOk()->assertJsonCount(3, 'data')->assertJsonStructure(['links', 'meta']);
        $this->getJson("/api/trainings/{$training->id}/registrations")->assertOk()->assertJsonCount(3, 'data');
    }
}
