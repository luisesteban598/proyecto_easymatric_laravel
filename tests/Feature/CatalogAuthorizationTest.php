<?php

namespace Tests\Feature;

use Tests\TestCase;

class CatalogAuthorizationTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    public function test_catalog_write_routes_require_authentication(): void
    {
        $routes = [
            ['/v1/academic-periods/store', 'post'],
            ['/v1/academic-years/store', 'post'],
            ['/v1/campuses/store', 'post'],
            ['/v1/class-groups/store', 'post'],
            ['/v1/grade-levels/store', 'post'],
            ['/v1/grade-subjects/store', 'post'],
            ['/v1/requirements/store', 'post'],
            ['/v1/requirement-types/store', 'post'],
            ['/v1/rols/store', 'post'],
            ['/v1/subjects/store', 'post'],
        ];

        foreach ($routes as [$uri, $method]) {
            $this->{$method . 'Json'}($uri, [])
                ->assertUnauthorized();
        }
    }

    public function test_catalog_reads_remain_available_to_the_frontend(): void
    {
        $this->getJson('/v1/academic-periods/list')->assertOk();
        $this->getJson('/v1/academic-years/list')->assertOk();
        $this->getJson('/v1/campuses/list')->assertOk();
        $this->getJson('/v1/class-groups/list')->assertOk();
        $this->getJson('/v1/grade-levels/list')->assertOk();
        $this->getJson('/v1/grade-subjects/list')->assertOk();
        $this->getJson('/v1/requirement-types/list')->assertOk();
        $this->getJson('/v1/subjects/list')->assertOk();
    }

    public function test_contact_messages_require_authentication_to_read(): void
    {
        $this->getJson('/v1/contact-messages/list')->assertUnauthorized();
        $this->postJson('/v1/contact-messages/store', [
            'full_name' => 'Persona Prueba',
            'email' => 'contact@example.test',
            'phone' => '3000000000',
            'subject' => 'Prueba',
            'body' => 'Mensaje público',
            'status' => 'pending',
        ])
            ->assertOk();
    }
}
