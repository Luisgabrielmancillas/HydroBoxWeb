<?php

use App\Models\ChMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('the administrator can open a conversation with any eligible worker and workers only see the administrator', function () {
    $admin = User::factory()->create(['role' => 'admin', 'name' => 'Elena Administradora']);
    $worker = User::factory()->create(['name' => 'Bruno Cultivo']);
    $other = User::factory()->create(['name' => 'Celia Cultivo']);
    User::factory()->unverified()->create(['name' => 'Pendiente de verificación']);

    $this->actingAs($admin)->get(route('chatify'))->assertOk()
        ->assertSee('Bruno Cultivo')->assertSee('Celia Cultivo')->assertDontSee('Pendiente de verificación');
    $this->actingAs($worker)->get(route('chatify'))->assertOk()
        ->assertSee('Elena Administradora')->assertDontSee('Celia Cultivo');
    $this->get(route('user', $other->id))->assertNotFound();
    $this->get(route('chat.messages', $other->id))->assertNotFound();
    $this->post(route('chat.send', $other->id), ['message' => 'Prueba de permisos'])->assertNotFound();
    $this->assertDatabaseCount('ch_messages', 0);
});

test('an authorized pair exchanges messages and only the author can remove them', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $worker = User::factory()->create();
    $this->actingAs($admin)->post(route('chat.send', $worker->id), ['message' => 'Revisa el cultivo <A>'])
        ->assertRedirect(route('user', $worker->id));
    $message = ChMessage::query()->sole();
    $this->actingAs($worker)->get(route('chat.messages', $admin->id))->assertOk()
        ->assertSee('Revisa el cultivo <A>');
    $this->assertDatabaseHas('ch_messages', ['id' => $message->id, 'seen' => true]);
    $this->delete(route('chat.delete', [$admin->id, $message->id]))->assertNotFound();
    $this->post(route('chat.send', $admin->id), ['message' => 'Lectura revisada'])
        ->assertRedirect(route('user', $admin->id));
    $this->actingAs($admin)->get(route('chat.messages', $worker->id))->assertSee('Lectura revisada');
    $this->delete(route('chat.delete', [$worker->id, $message->id]))->assertRedirect();
    $this->assertDatabaseMissing('ch_messages', ['id' => $message->id]);
});

test('new attachments are private to the authorized conversation', function () {
    Storage::fake('local');
    $admin = User::factory()->create(['role' => 'admin']);
    $worker = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($admin)->post(route('chat.send', $worker->id), [
        'file' => UploadedFile::fake()->createWithContent('bitacora.txt', 'Datos de prueba'),
    ])->assertRedirect(route('user', $worker->id));
    $file = json_decode(ChMessage::query()->sole()->attachment, true)['new_name'];
    Storage::disk('local')->assertExists('chatify-private/'.$file);
    $url = route('attachments.download', $file);
    $this->actingAs($worker)->get($url)->assertOk();
    $this->actingAs($other)->get($url)->assertNotFound();
});
