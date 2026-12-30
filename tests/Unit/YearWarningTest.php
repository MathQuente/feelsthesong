<?php

use App\Support\VersionPicker;

const OLD_SINGLE = 'single/EP com ano antigo: confira o ano';
const MAYBE_NEWER = 'coletânea ou trilha: o ano pode ser mais novo';

it('doubts the year of a release', function (string $album, string $date, ?string $warning) {
    expect(VersionPicker::yearWarnings($album, $date))->toBe($warning === null ? [] : [$warning]);
})->with([
    'old single' => ['Papum - Single', '1993-08-06', OLD_SINGLE],
    'old EP, date with time' => ['Kemuel Nation - EP', '1990-01-01 00:00:00', OLD_SINGLE],
    'last doubtful year' => ['Papum - Single', '2007-12-31', OLD_SINGLE],
    'first plausible year' => ['Papum - Single', '2008-01-01', null],
    'unknown date' => ['Papum - Single', '1900-01-01', null],
    'first known year' => ['Papum - Single', '1901-01-01', OLD_SINGLE],
    'no date' => ['Papum - Single', '', null],
    'plain album' => ['Mi Sangre', '1988-01-01', null],
    'single only in the name' => ['Single Ladies', '1990-01-01', null],
    'EP only starting a word' => ['Saga - Epic Tales', '1990-01-01', null],
    'greatest hits' => ['Greatest Hits', '2019-01-01', MAYBE_NEWER],
    'soundtrack' => ['Music From The Netflix Film', '2019-01-01', MAYBE_NEWER],
    'melhores' => ['As 30 Melhores', '2019-01-01', MAYBE_NEWER],
    'exitos' => ['Solo Lo Mejor - 20 Éxitos', '2002-01-01', MAYBE_NEWER],
    'acervo' => ['Série Acervo (Acervo Especial)', '1993-01-01', MAYBE_NEWER],
    'raizes' => ['Raizes Do Samba', '1998-01-01', MAYBE_NEWER],
    'millennium' => ['Novo Millennium', '2005-01-01', MAYBE_NEWER],
    'antigas' => ['Forró das Antigas', '2009-01-01', MAYBE_NEWER],
    'anniversary' => ['Warner 30 Anos', '2006-01-01', MAYBE_NEWER],
    'singles collection' => ['The 12" Singles', '2006-01-01', MAYBE_NEWER],
    'grandes' => ['20 Grandes Canções', '2006-01-01', MAYBE_NEWER],
]);

it('gives both reasons for an old compilation sold as an EP', function () {
    expect(VersionPicker::yearWarnings('Os Maiores Sucessos - EP', '1995-01-01'))->toBe([OLD_SINGLE, MAYBE_NEWER]);
});

it('leaves the version review as it was', function () {
    expect(VersionPicker::isCompilation('Warner 30 Anos'))->toBeFalse();
});
