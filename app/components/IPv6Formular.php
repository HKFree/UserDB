<?php

declare(strict_types=1);

namespace App\Components;

use App\Model\IPv6Prefix;
use App\Model\IPv6Vlastnik as Vlastnik;
use App\Services\IPv6Sluzba;
use Kdyby\Replicator\Container as Replicator;
use Nette\Application\UI\Form;
use Nette\Forms\Container;
use Nette\Forms\Controls\SelectBox;
use Nette\Utils\ArrayHash;

/** @phpstan-import-type Radek from IPv6Sluzba */
final class IPv6Formular
{
    public function __construct(private IPv6Sluzba $sluzba, private IPv6Prefix $model) {
    }

    /** @param callable(int): void $overPrava */
    public function pridej(Form $form, Vlastnik $typ, int $id, callable $overPrava): void {
        $otisk = $form->addHidden('ipv6Otisk');
        $radky = $this->pridejRadky($form, $typ);
        $this->pridejKontroluPrav($form, $id, $overPrava);
        if ($typ !== Vlastnik::Oblast) {
            $this->pridejNavrh($form, $radky, $typ);
        }
        if ($id !== 0 && $form->isSubmitted() === false) {
            $puvodni = $this->model->vlastni($typ, $id);
            $otisk->setDefaultValue($this->sluzba->otisk($puvodni));
            foreach ($puvodni as $zaznam) {
                $radky->createOne((string) $zaznam->id)->setValues($zaznam);
            }
        }
    }

    private function pridejRadky(Form $form, Vlastnik $typ): Replicator {
        $nazev = $typ === Vlastnik::Ap ? 'IPv6 subnet' : 'IPv6 prefix';
        $delka = implode(' nebo /', $typ->delky());
        $radky = $form->addDynamic('ipv6', static function (Container $radek) use ($typ, $nazev, $delka): void {
            $radek->addHidden('id');
            $radek->addText('prefix', "$nazev /$delka")->setRequired("Zadejte $nazev /$delka, nebo odstraňte prázdný řádek.");
            $radek->addText('popis', $typ === Vlastnik::Clen ? 'Poznámka' : 'Popis');
            $radek->addSubmit('remove', 'Odstranit')->setHtmlAttribute('class', 'btn btn-danger btn-xs')->addRemoveOnClick();
        });
        $radky->addSubmit('add', "+ Přidat $nazev")->setHtmlAttribute('class', 'btn btn-xs ip-subnet-form-add')
            ->setValidationScope([])->addCreateOnClick(true);
        return $radky;
    }

    /** @param callable(int): void $overPrava */
    private function pridejKontroluPrav(Form $form, int $id, callable $overPrava): void {
        $form->onValidate[] = static function () use ($form, $id, $overPrava): void {
            $post = $form->getHttpData();
            if (is_array($post) && (isset($post['ipv6']) || isset($post['ipv6Otisk']))) {
                $overPrava($id);
                if (isset($post['id']) && (int) $post['id'] !== $id) {
                    $overPrava((int) $post['id']);
                }
            }
        };
    }

    private function pridejNavrh(Form $form, Replicator $radky, Vlastnik $typ): void {
        /** @var SelectBox $vyber */
        $vyber = $form[$typ === Vlastnik::Clen ? 'Ap_id' : 'Oblast_id'];
        $tlacitko = $radky->addSubmit('volny', 'Přidat volný /' . $typ->delky()[0])
            ->setHtmlAttribute('class', 'btn btn-xs ip-subnet-form-add')->setValidationScope([]);
        $tlacitko->onClick[] = function () use ($form, $radky, $vyber, $typ): void {
            $form->onSuccess = [];
            $zapsane = [];
            foreach ($radky->getContainers() as $radek) {
                $zapsane[] = (string) $radek['prefix']->getValue();
            }
            try {
                $navrh = $this->sluzba->navrh($typ, (int) $vyber->getValue(), $zapsane);
                $radky->createOne()->setValues(['prefix' => $navrh]);
            } catch (\DomainException $chyba) {
                $form->addError($chyba->getMessage());
            }
        };
    }

    /** Oddělí hodnoty pro IPv6 od sloupců ukládaných k AP nebo členovi.
     * @param ArrayHash<mixed> $values
     * @return array{radky: list<Radek>, otisk: string}
     */
    public function oddel(ArrayHash $values): array {
        $radky = [];
        foreach ($values->ipv6 as $radek) {
            if ($radek->id !== '' && ctype_digit((string) $radek->id) === false) {
                throw new \DomainException('Neplatné číslo řádku IPv6. Načtěte formulář znovu.');
            }
            $radky[] = ['id' => (int) $radek->id, 'prefix' => $radek->prefix, 'popis' => $radek->popis];
        }
        $otisk = (string) $values->ipv6Otisk;
        unset($values['ipv6'], $values['ipv6Otisk']);
        return ['radky' => $radky, 'otisk' => $otisk];
    }
}
