<?php

use App\Models\Friendship;
use App\Models\User;
use App\Notifications\FriendRequestReceivedNotification;
use App\Services\Friends\FriendshipService;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

it('finds a discoverable user by email', function () {
    actingAsUser();
    $target = User::factory()->create(['email' => 'target@example.com', 'discoverable' => true]);

    $this->getJson('/api/friends/search?email=target@example.com')
        ->assertOk()
        ->assertJsonPath('data.id', $target->id)
        ->assertJsonMissingPath('data.email');
});

it('finds a discoverable user by bgg_username', function () {
    actingAsUser();
    $target = User::factory()->create(['bgg_username' => 'targetbgg', 'discoverable' => true]);

    $this->getJson('/api/friends/search?bgg_username=targetbgg')
        ->assertOk()
        ->assertJsonPath('data.id', $target->id);
});

it('finds a user by bgg_username regardless of case', function () {
    actingAsUser();
    // Stored exactly as entered (BGG's own API is case-sensitive on
    // this) - only the comparison at search time should be
    // case-insensitive, found live: a real username like "OdeiRZ"
    // searched as "odeirz" found nobody.
    $target = User::factory()->create(['bgg_username' => 'OdeiRZ', 'discoverable' => true]);

    $this->getJson('/api/friends/search?bgg_username=odeirz')
        ->assertOk()
        ->assertJsonPath('data.id', $target->id);

    $this->getJson('/api/friends/search?bgg_username=ODEIRZ')
        ->assertOk()
        ->assertJsonPath('data.id', $target->id);
});

it('responds the same way for an email that does not exist and one that exists but is not discoverable, to avoid leaking which emails are registered', function () {
    actingAsUser();
    User::factory()->create(['email' => 'private@example.com', 'discoverable' => false]);

    $forNonExistent = $this->getJson('/api/friends/search?email=nobody@example.com')->assertOk();
    $forPrivate = $this->getJson('/api/friends/search?email=private@example.com')->assertOk();

    expect($forNonExistent->json())->toBe($forPrivate->json());
    expect($forNonExistent->json('data'))->toBeNull();
});

it('never returns yourself in a search, even if you are discoverable', function () {
    $me = actingAsUser();
    $me->update(['discoverable' => true, 'email' => 'me@example.com']);

    $this->getJson('/api/friends/search?email=me@example.com')
        ->assertOk()
        ->assertJsonPath('data', null);
});

it('creates a pending friend request', function () {
    $me = actingAsUser();
    $target = User::factory()->create(['discoverable' => true]);

    $this->postJson('/api/friends/requests', ['user_id' => $target->id])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending');

    $this->assertDatabaseHas('friendships', [
        'requester_id' => $me->id,
        'recipient_id' => $target->id,
        'status' => 'pending',
    ]);
});

it('still creates the friend request even if the notification email fails to send', function () {
    // Reproduces a real failure found testing this live: a mail transport
    // error (Resend rejecting a @example.com recipient locally) turned an
    // already-successful request into a 500, with the row still saved but
    // no way for the user to tell it had actually gone through. Binding a
    // ChannelManager that always throws (rather than mailing for real,
    // which the test mailer - MAIL_MAILER=array in phpunit.xml - never
    // fails at) reproduces that same failure path directly.
    $me = actingAsUser();
    $target = User::factory()->create(['discoverable' => true]);

    app()->bind(ChannelManager::class, fn () => new class
    {
        public function send($notifiables, $notification): void
        {
            throw new RuntimeException('mail transport down');
        }
    });

    $this->postJson('/api/friends/requests', ['user_id' => $target->id])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending');

    $this->assertDatabaseHas('friendships', [
        'requester_id' => $me->id,
        'recipient_id' => $target->id,
        'status' => 'pending',
    ]);
});

it('emails the recipient when a new pending request is created', function () {
    Notification::fake();
    $me = actingAsUser();
    $target = User::factory()->create(['discoverable' => true]);

    $this->postJson('/api/friends/requests', ['user_id' => $target->id])->assertCreated();

    Notification::assertSentTo($target, FriendRequestReceivedNotification::class);
});

it('points the friend request email at the frontend friends page', function () {
    Notification::fake();
    $me = actingAsUser();
    $target = User::factory()->create(['discoverable' => true]);

    $this->postJson('/api/friends/requests', ['user_id' => $target->id]);

    Notification::assertSentTo(
        $target,
        FriendRequestReceivedNotification::class,
        function (FriendRequestReceivedNotification $notification) use ($target) {
            $mail = $notification->toMail($target);

            expect($mail->actionUrl)->toBe('http://localhost:5173/friends');

            return true;
        }
    );
});

it('does not email anyone when a request auto-accepts a mutual pending one', function () {
    Notification::fake();
    $me = actingAsUser();
    $other = User::factory()->create(['discoverable' => true]);
    Friendship::factory()->create(['requester_id' => $other->id, 'recipient_id' => $me->id]);

    $this->postJson('/api/friends/requests', ['user_id' => $other->id])->assertCreated();

    Notification::assertNothingSent();
});

it('rejects sending yourself a friend request', function () {
    $me = actingAsUser();

    $this->postJson('/api/friends/requests', ['user_id' => $me->id])
        ->assertUnprocessable();
});

it('rejects a request to a non-discoverable user, even naming their user_id directly', function () {
    actingAsUser();
    $target = User::factory()->create(['discoverable' => false]);

    $this->postJson('/api/friends/requests', ['user_id' => $target->id])
        ->assertUnprocessable();

    $this->assertDatabaseMissing('friendships', ['recipient_id' => $target->id]);
});

it('rejects a request to a user_id that does not exist at all, with the same message as a non-discoverable one', function () {
    actingAsUser();

    $forMissing = $this->postJson('/api/friends/requests', ['user_id' => 999999])->assertUnprocessable();

    $target = User::factory()->create(['discoverable' => false]);
    $forPrivate = $this->postJson('/api/friends/requests', ['user_id' => $target->id])->assertUnprocessable();

    expect($forMissing->json('errors.user_id.0'))->toBe($forPrivate->json('errors.user_id.0'));
});

it('rejects a duplicate pending request', function () {
    $me = actingAsUser();
    $target = User::factory()->create(['discoverable' => true]);
    Friendship::factory()->create(['requester_id' => $me->id, 'recipient_id' => $target->id]);

    $this->postJson('/api/friends/requests', ['user_id' => $target->id])
        ->assertUnprocessable();
});

it('rejects a request when already friends', function () {
    $me = actingAsUser();
    $target = User::factory()->create(['discoverable' => true]);
    Friendship::factory()->accepted()->create(['requester_id' => $me->id, 'recipient_id' => $target->id]);

    $this->postJson('/api/friends/requests', ['user_id' => $target->id])
        ->assertUnprocessable();
});

it('auto-accepts instead of duplicating when the target already sent a pending request the other way', function () {
    $me = actingAsUser();
    $other = User::factory()->create(['discoverable' => true]);
    $reverse = Friendship::factory()->create(['requester_id' => $other->id, 'recipient_id' => $me->id]);

    $this->postJson('/api/friends/requests', ['user_id' => $other->id])
        ->assertCreated()
        ->assertJsonPath('data.status', 'accepted');

    expect($reverse->fresh()->status)->toBe('accepted');
    expect(Friendship::count())->toBe(1);
});

it('resolves via the pair_key unique index, not just the SELECT checks, when two concurrent requests race for the same pair', function () {
    // The SELECT-then-INSERT checks in sendRequest() only protect against
    // sequential requests - to prove the DB-level unique index is what
    // actually closes the race between two genuinely concurrent
    // processes, this simulates the other process's INSERT landing in
    // the gap between our own SELECT checks (which find nothing) and our
    // own INSERT, via the model's creating() event - the earliest point
    // this test can intervene without duplicating sendRequest()'s
    // internals by hand.
    $me = actingAsUser();
    $other = User::factory()->create(['discoverable' => true]);

    Friendship::creating(function () use ($other, $me) {
        DB::table('friendships')->insert([
            'requester_id' => $other->id,
            'recipient_id' => $me->id,
            'status' => 'pending',
            'pair_key' => Friendship::pairKey($me->id, $other->id),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    try {
        $result = app(FriendshipService::class)->sendRequest($me, $other->id);
    } finally {
        // Model event listeners registered via the static creating()
        // method live on Eloquent's dispatcher for the rest of the test
        // process, not just this test - without this, every Friendship
        // created afterwards (including by other test files) would keep
        // inserting this same row a second time.
        Friendship::flushEventListeners();
    }

    // The race is won by whichever INSERT the database serializes first -
    // here, that's the hooked one (recipient_id => $me->id), so this
    // resolves as an auto-accept of that row, exactly like the
    // already-covered non-racing case above. What this test actually
    // proves is the important part: no unhandled QueryException, and
    // never two rows for the same pair.
    expect($result->status)->toBe('accepted');
    expect(Friendship::count())->toBe(1);
})->skip(fn () => DB::getDriverName() === 'pgsql', 'The simulated second process shares the test transaction, which PostgreSQL aborts on the unique violation; a real separate connection would not.');

it('lets the recipient accept a pending request', function () {
    $recipient = actingAsUser();
    $requester = User::factory()->create();
    $friendship = Friendship::factory()->create(['requester_id' => $requester->id, 'recipient_id' => $recipient->id]);

    $this->postJson("/api/friends/requests/{$friendship->id}/accept")
        ->assertOk()
        ->assertJsonPath('data.status', 'accepted');
});

it('rejects accepting a request from anyone other than the recipient', function () {
    actingAsUser();
    $requester = User::factory()->create();
    $recipient = User::factory()->create();
    $friendship = Friendship::factory()->create(['requester_id' => $requester->id, 'recipient_id' => $recipient->id]);

    $this->postJson("/api/friends/requests/{$friendship->id}/accept")->assertForbidden();
});

it('lets the recipient decline a pending request', function () {
    $recipient = actingAsUser();
    $requester = User::factory()->create();
    $friendship = Friendship::factory()->create(['requester_id' => $requester->id, 'recipient_id' => $recipient->id]);

    $this->deleteJson("/api/friends/requests/{$friendship->id}")->assertNoContent();

    $this->assertDatabaseMissing('friendships', ['id' => $friendship->id]);
});

it('lets the requester cancel a pending request', function () {
    $requester = actingAsUser();
    $recipient = User::factory()->create();
    $friendship = Friendship::factory()->create(['requester_id' => $requester->id, 'recipient_id' => $recipient->id]);

    $this->deleteJson("/api/friends/requests/{$friendship->id}")->assertNoContent();
});

it('lets either side unfriend an accepted relationship', function () {
    $me = actingAsUser();
    $friend = User::factory()->create();
    $friendship = Friendship::factory()->accepted()->create(['requester_id' => $friend->id, 'recipient_id' => $me->id]);

    $this->deleteJson("/api/friends/requests/{$friendship->id}")->assertNoContent();

    $this->assertDatabaseMissing('friendships', ['id' => $friendship->id]);
});

it('rejects deleting a friendship a third party is not part of', function () {
    actingAsUser();
    $a = User::factory()->create();
    $b = User::factory()->create();
    $friendship = Friendship::factory()->create(['requester_id' => $a->id, 'recipient_id' => $b->id]);

    $this->deleteJson("/api/friends/requests/{$friendship->id}")->assertForbidden();

    $this->assertDatabaseHas('friendships', ['id' => $friendship->id]);
});

it('lists only accepted friends, merging both directions, never pending ones', function () {
    $me = actingAsUser();
    $friendAsRequester = User::factory()->create(['name' => 'Friend One']);
    $friendAsRecipient = User::factory()->create(['name' => 'Friend Two']);
    $stillPending = User::factory()->create(['name' => 'Pending']);
    $asRequesterFriendship = Friendship::factory()->accepted()->create(['requester_id' => $me->id, 'recipient_id' => $friendAsRequester->id]);
    Friendship::factory()->accepted()->create(['requester_id' => $friendAsRecipient->id, 'recipient_id' => $me->id]);
    Friendship::factory()->create(['requester_id' => $me->id, 'recipient_id' => $stillPending->id]);

    $response = $this->getJson('/api/friends')->assertOk();

    $entries = collect($response->json('data'));
    expect($entries->pluck('user.name'))
        ->toContain('Friend One')
        ->toContain('Friend Two')
        ->not->toContain('Pending');
    // Each entry carries its own friendship row id, not just the friend's
    // user id - "quitar amigo" needs it for DELETE /friends/requests/{id}.
    expect($entries->firstWhere('user.name', 'Friend One')['id'])->toBe($asRequesterFriendship->id);
});

it('splits pending requests into incoming and outgoing', function () {
    $me = actingAsUser();
    $incomingFrom = User::factory()->create(['name' => 'Sent To Me']);
    $outgoingTo = User::factory()->create(['name' => 'I Sent This']);
    Friendship::factory()->create(['requester_id' => $incomingFrom->id, 'recipient_id' => $me->id]);
    Friendship::factory()->create(['requester_id' => $me->id, 'recipient_id' => $outgoingTo->id]);

    $response = $this->getJson('/api/friends/requests')->assertOk();

    expect($response->json('data.incoming.0.user.name'))->toBe('Sent To Me');
    expect($response->json('data.outgoing.0.user.name'))->toBe('I Sent This');
});

it('rejects every friends endpoint from a guest', function () {
    $this->getJson('/api/friends')->assertUnauthorized();
    $this->getJson('/api/friends/search?email=a@example.com')->assertUnauthorized();
    $this->getJson('/api/friends/requests')->assertUnauthorized();
    $this->postJson('/api/friends/requests', ['user_id' => 1])->assertUnauthorized();
    $this->postJson('/api/friends/requests/1/accept')->assertUnauthorized();
    $this->deleteJson('/api/friends/requests/1')->assertUnauthorized();
});

it('does not pick anyone when two accounts share the same bgg_username', function () {
    actingAsUser();
    User::factory()->create(['bgg_username' => 'repetido', 'discoverable' => true]);
    User::factory()->create(['bgg_username' => 'Repetido', 'discoverable' => true]);

    $this->getJson('/api/friends/search?bgg_username=repetido')->assertOk()->assertJsonPath('data', null);
});

it('does not email the recipient when the sender has not verified their own email', function () {
    Notification::fake();
    $me = actingAsUser();
    $me->forceFill(['email_verified_at' => null])->save();
    $target = User::factory()->create(['discoverable' => true]);

    $this->postJson('/api/friends/requests', ['user_id' => $target->id])->assertCreated();

    Notification::assertNothingSent();
});

it('emails the recipient once a day at most, even if the request is cancelled and sent again', function () {
    Notification::fake();
    actingAsUser();
    $target = User::factory()->create(['discoverable' => true]);

    foreach (range(1, 3) as $_) {
        $id = $this->postJson('/api/friends/requests', ['user_id' => $target->id])->assertCreated()->json('data.id');
        $this->deleteJson("/api/friends/requests/{$id}")->assertNoContent();
    }

    Notification::assertSentToTimes($target, FriendRequestReceivedNotification::class, 1);
});

it('writes to the recipient in their own language, not in the sender\'s', function () {
    Notification::fake();
    $target = User::factory()->create(['discoverable' => true]);
    $target->rememberLocale('en');
    actingAsUser();

    $this->postJson('/api/friends/requests', ['user_id' => $target->id], ['Accept-Language' => 'es'])->assertCreated();

    Notification::assertSentTo($target, FriendRequestReceivedNotification::class, fn ($notification) => $notification->locale === 'en');
});

it('remembers the language of the app when it opens, without changing its ETag', function () {
    $user = actingAsUser();
    $this->travel(1)->minutes();

    $etag = $this->getJson('/api/bootstrap', ['Accept-Language' => 'es'])->headers->get('ETag');
    expect($user->fresh()->getAttribute('locale'))->toBe('es');

    $this->getJson('/api/bootstrap', ['Accept-Language' => 'en', 'If-None-Match' => $etag])->assertStatus(304);
    expect($user->fresh()->getAttribute('locale'))->toBe('en');
});
