<?php

declare(strict_types=1);

use App\Domain\Shared\Letter\Actions\Letter\PrintLetter;
use App\Domain\Shared\Letter\Actions\Letter\PrintManualLetter;
use App\Domain\Shared\Letter\Enums\NumberingMode;
use App\Domain\Shared\Letter\Enums\SignerRequirement;
use App\Domain\Shared\Letter\Models\Letter;
use App\Domain\Shared\Letter\Support\LetterData;
use App\Domain\Shared\Letter\Support\LetterType;
use App\Domain\Shared\Letter\Support\PrintDetails;
use App\Domain\Shared\Organization\Models\Organization;
use App\Domain\Shared\Organization\Models\Position;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelPdf\Facades\Pdf;
use Tests\Fixtures\Support\LabelledFieldsNoticeLetter;
use Tests\Fixtures\Support\MalayNoticeLetter;
use Tests\Fixtures\Support\NoticeLetter;
use Tests\Fixtures\Support\PermitLabelledLetter;
use Tests\Fixtures\Support\RecordingNoticeLetter;
use Tests\Fixtures\Support\RemarkNoticeLetter;

beforeEach(function (): void {
    config()->set('system.letters.types', ['notice' => NoticeLetter::class]);
    $this->date = CarbonImmutable::parse('2026-03-01');
});

it('turns the mapping into validated letter data', function (): void {
    $organization = Organization::factory()->create(['name' => 'Acme']);

    $data = (new NoticeLetter)->letterData($organization, $this->date);

    expect($data)->toBeInstanceOf(LetterData::class)
        ->and($data->organizationName)->toBe('Acme')
        ->and($data->works)->toBeNull()
        ->and($data->issuedOn->toDateString())->toBe('2026-03-01');
});

it('refuses undeclared letter data', function (): void {
    new NoticeLetter(extraKey: 'x')->letterData(Organization::factory()->create(), $this->date);
})->throws(LogicException::class, 'notice: undeclared letter data [x]');

it('refuses missing letter data', function (): void {
    new NoticeLetter(drop: 'organizationName')->letterData(Organization::factory()->create(), $this->date);
})->throws(LogicException::class, 'notice: missing letter data [organizationName]');

it('reads an optional field that the mapping leaves out as null', function (): void {
    config()->set('system.letters.types', ['remark' => RemarkNoticeLetter::class]);

    expect((new RemarkNoticeLetter)->letterData(Organization::factory()->create(), $this->date)->remark)->toBeNull();
});

it('refuses a value that fails its field rule', function (): void {
    $organization = Organization::factory()->create();
    $organization->name = str_repeat('a', 256);

    (new NoticeLetter)->letterData($organization, $this->date);
})->throws(ValidationException::class);

it('maps letter abilities to source abilities', function (): void {
    $type = new NoticeLetter;

    expect($type->sourceAbility('view'))->toBe('view')
        ->and($type->sourceAbility('print'))->toBe('view')
        ->and($type->sourceAbility('create'))->toBe('update')
        ->and($type->sourceAbility('update'))->toBe('update')
        ->and($type->sourceAbility('delete'))->toBe('update');
});

it('has safe defaults', function (): void {
    $type = new NoticeLetter;

    expect($type->dateFormat())->toBe('d MMMM y')
        ->and($type->locale())->toBe(config('system.locale'))
        ->and($type->signer())->toBe(SignerRequirement::Optional)
        ->and($type->keepsPrints())->toBeFalse()
        ->and($type->offersCarbonCopies())->toBeTrue()
        ->and($type->offersLetterhead())->toBeTrue()
        ->and($type->offersComputerSigned())->toBeFalse()
        ->and($type->lockedFields())->toBeEmpty()
        ->and($type->extraFields())->toBeEmpty()
        ->and($type->creatableByHand())->toBeTrue()
        ->and($type->deletable())->toBeTrue();
});

test('a letter type fills no extra field by default', function (): void {
    $user = User::factory()->make();

    expect((new NoticeLetter)->extraDefaults($user, $user))->toBeEmpty();
});

test('the label is the headline of the config key by default', function (): void {
    config()->set('system.letters.types', ['late_notice' => NoticeLetter::class]);

    expect(new NoticeLetter()->label())->toBe('Late Notice');
});

test('a letter type can override its label', function (): void {
    config()->set('system.letters.types', ['labelled' => PermitLabelledLetter::class]);

    expect(new PermitLabelledLetter()->label())->toBe('Permit Approval');
});

function labelledLetterDataErrors(Organization $organization, CarbonImmutable $date): array
{
    try {
        (new LabelledFieldsNoticeLetter)->letterData($organization, $date);
    } catch (ValidationException $validationException) {
        return $validationException->errors();
    }

    throw new RuntimeException('The data was not refused.');
}

it('names a group member by its label when a value fails its rule', function (): void {
    config()->set('system.letters.types', ['labelled' => LabelledFieldsNoticeLetter::class]);
    $organization = Organization::factory()->create();
    $organization->name = str_repeat('a', 256);

    expect(labelledLetterDataErrors($organization, $this->date)['works.contractor'])->toBe(['The contractor name field must not be greater than 255 characters.']);

    app()->setLocale('ms');

    expect(labelledLetterDataErrors($organization, $this->date)['works.contractor'])->toBe(['Medan contractor name tidak boleh melebihi 255 aksara.']);
});

test('a letter type formats a date in its format and locale', function (string $type, string $expected): void {
    config()->set('system.locale', 'en');
    config()->set('system.letters.types', ['notice' => NoticeLetter::class, 'malay' => MalayNoticeLetter::class]);

    expect(resolve($type)->letterDate(CarbonImmutable::parse('2026-03-01')))->toBe($expected);
})->with([
    'English' => [NoticeLetter::class, '1 March 2026'],
    'Malay' => [MalayNoticeLetter::class, '1 Mac 2026'],
]);

test('the numbered hook changes nothing by default', function (): void {
    $letter = Letter::factory()->ofType('notice')->create(['reference_number' => 'REF/1']);
    $source = $letter->source;
    assert($source instanceof Organization);

    new NoticeLetter()->numbered($letter, $source, User::factory()->create());

    expect($letter->isDirty())->toBeFalse()
        ->and($source->isDirty())->toBeFalse()
        ->and($letter->fresh()?->reference_number)->toBe('REF/1');
});

test('a preview and a manual letter do not call the numbered hook', function (): void {
    Pdf::fake();
    config()->set('system.letters.types', ['recording' => RecordingNoticeLetter::class]);
    $type = RecordingNoticeLetter::bind(NumberingMode::Automatic);
    $printer = User::factory()->create();
    Profile::factory()->for(Organization::factory())->for($printer)->create();

    PrintLetter::make()->execute(Letter::factory()->ofType('recording')->create(), $printer, preview: true);
    PrintManualLetter::make()->execute(
        type: $type,
        data: ['organizationName' => 'Acme', 'works' => null, 'issuedOn' => '2026-03-01'],
        extra: [],
        details: new PrintDetails('REF-9', null, $this->date, null, [], false, false),
        actor: $printer,
    );

    expect($type->calls)->toBeEmpty();
});

function letterTypeStaff(string $name, ?Organization $organization, bool $position = true): User
{
    $user = User::factory()->create(['name' => $name]);
    $positionId = $position && $organization instanceof Organization ? Position::factory()->for($organization)->create()->id : null;
    Profile::factory()->for($user)->create(['organization_id' => $organization?->id, 'position_id' => $positionId]);

    return $user;
}

test('the base signer query has the users with a position in the organization of the printer, by name', function (): void {
    $organization = Organization::factory()->create();
    $printer = letterTypeStaff('Printer', $organization, position: false);
    $zainab = letterTypeStaff('Zainab', $organization);
    $aminah = letterTypeStaff('Aminah', $organization);
    letterTypeStaff('No Position', $organization, position: false);
    letterTypeStaff('Outside', Organization::factory()->create());

    expect(LetterType::signerQuery($printer, false)->pluck('id')->all())->toBe([$aminah->id, $zainab->id]);
});

test('the base signer query across organizations has the users with a position in every organization', function (): void {
    $organization = Organization::factory()->create();
    $printer = letterTypeStaff('Printer', $organization, position: false);
    $inside = letterTypeStaff('Inside', $organization);
    $outside = letterTypeStaff('Outside', Organization::factory()->create());
    letterTypeStaff('No Position', $organization, position: false);

    expect(LetterType::signerQuery($printer, true)->pluck('id')->all())->toBe([$inside->id, $outside->id]);
});

test('the base signer query has no user for a printer without an organization, unless across organizations', function (): void {
    $printer = letterTypeStaff('Printer', null, position: false);
    $staff = letterTypeStaff('Staff', Organization::factory()->create());
    $loose = letterTypeStaff('Loose', null, position: false);
    Profile::query()->whereBelongsTo($loose)->update(['position_id' => Position::factory()->create()->id]);

    expect(LetterType::signerQuery($printer, false)->count())->toBe(0)
        ->and(LetterType::signerQuery($printer, true)->pluck('id')->all())->toBe([$loose->id, $staff->id]);
});

test('a letter type without an override keeps the signers with a source', function (): void {
    $users = User::query();
    $source = Organization::factory()->create();

    expect(new NoticeLetter()->signers($users, User::factory()->create(), $source))->toBe($users);
});
