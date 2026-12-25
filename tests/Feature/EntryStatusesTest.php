<?php

use App\Enums\EntryStatus;
use App\Enums\EntryStatusContract;
use App\Facades\EntryType;
use App\Models\Entry;
use App\Models\InternalEntry;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

enum TicketStatus: string implements EntryStatusContract
{
    case Open = 'open';
    case OnHold = 'on-hold';
    case Closed = 'closed';

    public function config(): array
    {
        return match ($this) {
            self::Open => ['public' => true],
            self::OnHold => ['name' => 'Waiting'],
            default => [],
        };
    }
}

enum ReservedStatus: string implements EntryStatusContract
{
    case Active = 'active';
    case Binned = 'trash';

    public function config(): array
    {
        return [];
    }
}

class Ticket extends Entry
{
    public static string $type = 'ticket';

    public static function config(): array
    {
        return ['statuses' => TicketStatus::class];
    }
}

class InternalSnippet extends InternalEntry
{
    public static string $type = 'snippet';

    public static function config(): array
    {
        return ['statuses' => [EntryStatus::Draft, EntryStatus::Publish]];
    }
}

function registerTickets(): void
{
    EntryType::register(Ticket::class, [], 'plugins/tickets');
}

test('entries give the status their type lists, starting with the first one', function () {
    registerTickets();
    $ticket = Entry::create(['type' => 'ticket', 'name' => 'Bug', 'owner' => 'core']);

    expect($ticket->status)->toBe(TicketStatus::Open)
        ->and($ticket->fresh()->status)->toBe(TicketStatus::Open)
        ->and($ticket->toArray()['status'])->toBe('open');

    $ticket->update(['status' => 'closed']);
    expect($ticket->status)->toBe(TicketStatus::Closed);

    $ticket->delete();
    expect($ticket->status)->toBe(EntryStatus::Trash);

    $ticket->restore();
    expect($ticket->status)->toBe(TicketStatus::Open);
});

test('entries of deactivated plugins give the key of their status', function () {
    $ticket = Entry::factory()->create(['type' => 'ticket', 'status' => 'on-hold']);

    expect($ticket->fresh()->status)->toBe('on-hold')
        ->and($ticket->url())->toBeNull();
});

test('the site only shows the published entries of content types, whatever their other statuses', function () {
    registerTickets();
    $open = Entry::factory()->create(['type' => 'ticket', 'status' => TicketStatus::Open]);
    $published = Entry::factory()->published()->create(['type' => 'page']);

    expect(Entry::pluck('id')->all())->toBe([$published->id])
        ->and(Ticket::count())->toBe(0)
        ->and($open->url())->toBeNull()
        ->and($published->url())->not->toBeNull();
});

test('internal entries have public statuses of their own, without being served', function () {
    EntryType::register(InternalSnippet::class, [], 'core');
    $draft = InternalSnippet::create(['name' => 'Draft', 'owner' => 'core']);
    $snippet = InternalSnippet::create(['name' => 'Banner', 'status' => EntryStatus::Publish, 'owner' => 'core']);

    expect(InternalSnippet::pluck('id')->all())->toBe([$snippet->id])
        ->and($draft->isPublic())->toBeFalse()
        ->and($snippet->isPublic())->toBeTrue()
        ->and($snippet->url())->toBeNull();
    get($snippet->path())->assertNotFound();
});

test('the entry editor offers the statuses of the entry type', function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));
    registerTickets();
    $open = Entry::factory()->create(['type' => 'ticket', 'name' => 'Login fails', 'status' => TicketStatus::Open]);

    Livewire::test('pages::dashboard.entry', ['type' => 'ticket'])->assertSet('values.status', 'open');
    Livewire::test('pages::dashboard.entry', ['type' => 'ticket', 'entry' => $open->id])
        ->set('values.status', EntryStatus::Publish)
        ->call('save')
        ->assertHasErrors('values.status')
        ->set('values.status', 'closed')
        ->call('save')
        ->assertHasNoErrors();

    expect($open->fresh()->status)->toBe(TicketStatus::Closed);
});

test('adds a status to an entry type of another package', function () {
    EntryType::addStatus('page', TicketStatus::OnHold);

    expect(EntryType::statuses('page')->pluck('name', 'key')->all())->toBe(['draft' => 'Draft', 'publish' => 'Published', 'on-hold' => 'Waiting'])
        ->and(EntryType::statuses('post')->has('on-hold'))->toBeFalse();
});

test('entry types do not list the reserved statuses', function () {
    expect(fn () => EntryType::register('order', ['statuses' => ReservedStatus::class], 'plugins/shop'))
        ->toThrow(DomainException::class, 'Entry status [trash] is reserved.')
        ->and(EntryType::has('order'))->toBeFalse()
        ->and(fn () => EntryType::addStatus('page', EntryStatus::Internal))
        ->toThrow(DomainException::class, 'Entry status [internal] is reserved.');
});
