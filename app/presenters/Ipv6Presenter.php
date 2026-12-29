<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Model\IPv6Rozsah;
use App\Model\IPv6Vlastnik as Vlastnik;
use App\Model\SpravceOblasti;
use Nette\Application\UI\Form;
use Nette\Database\Table\ActiveRow;
use Nette\Utils\ArrayHash;

final class Ipv6Presenter extends BasePresenter
{
    public function __construct(private SpravceOblasti $spravci) {
        parent::__construct();
    }

    private function overOblast(int $id): void {
        $this->vyzadujOpravneni($this->smiUpravitPrefixyOblasti($id));
    }

    public function actionOblast(int $id): void {
        $oblast = $this->oblast->find($id);
        if ($oblast === null) {
            $this->error('Oblast nebyla nalezena.');
        }
        $this->overOblast($id);
        $this->template->oblast = $oblast;
    }

    protected function createComponentOblastForm(): Form {
        if ($this->getAction() !== 'oblast') {
            $this->error('Formulář oblasti nebyl nalezen.');
        }
        $form = new Form($this, 'oblastForm');
        $this->ipv6Formular->pridej($form, Vlastnik::Oblast, (int) $this->id, $this->overOblast(...));
        $form->addSubmit('save', 'Uložit')->setHtmlAttribute('class', 'btn btn-success default btn-edit-save');
        $form->onSuccess[] = $this->oblastFormSucceded(...);
        return $form;
    }

    /** @param ArrayHash<mixed> $values */
    public function oblastFormSucceded(Form $form, ArrayHash $values): void {
        $id = (int) $this->id;
        $this->overOblast($id);
        if ($this->odeslanoTlacitkemUlozit($form) === false) {
            return;
        }
        try {
            $data = $this->ipv6Formular->oddel($values);
            $this->ipv6->atomickyProOblast(fn () => $this->ipv6Sluzba->uloz(Vlastnik::Oblast, $id, $data['radky'], $data['otisk']));
        } catch (\DomainException $chyba) {
            $this->chybaIpv6($form, $chyba);
            return;
        }
        $this->redirect('Ap:list', ['id' => $id]);
    }

    public function renderPlan(): void {
        $this->template->plan = $this->ipv6Sluzba->plan();
    }

    public function actionBlok(string $prefix): void {
        try {
            $this->template->blok = $this->ipv6Sluzba->blok($prefix);
        } catch (\DomainException) {
            $this->error('Zadejte IPv6 blok /40 z povoleného rozsahu.');
        }
    }

    public function renderPrehled(int $id): void {
        $zaznam = $this->ipv6->find($id);
        if ($zaznam === null || $zaznam->Uzivatel_id !== null) {
            $this->error('IPv6 rozsah pro přehled nebyl nalezen.');
        }
        $sit = new IPv6Rozsah($zaznam->prefix);
        $obsazene = $this->ipv6Sluzba->obsazene($zaznam->prefix);
        $prava = $this->pravaDrzitelu($obsazene);
        $drzitele = [];
        foreach ($obsazene as $blok) {
            if ($blok->Ap_id !== null) {
                $drzitele[$blok->Ap_id] ??= [
                    'nazev' => $blok->Ap->jmeno,
                    'odkaz' => isset($prava[$blok->Ap_id]) ? $this->link('Ap:show', ['id' => $blok->Ap_id]) : null,
                ];
            } else {
                $drzitele[$blok->Uzivatel_id] ??= [
                    'nazev' => $blok->Uzivatel_id . ' · ' . $blok->Uzivatel->nick,
                    'odkaz' => isset($prava[$blok->Uzivatel_id]) ? $this->link('Uzivatel:show', ['id' => $blok->Uzivatel_id]) : null,
                ];
            }
        }
        $this->template->zaznam = $zaznam;
        $this->template->bloky = $sit->bloky();
        $this->template->rozdeleni = $sit->delka === 44 ? (string) $sit->nadrazeny(40) : null;
        $this->template->obsazene = $obsazene;
        $this->template->drzitele = $drzitele;
        $this->template->volny = $this->ipv6Sluzba->volny($zaznam->prefix, [], $obsazene);
    }

    /** Jeden přehled má za držitele buď jen AP, nebo jen členy.
     * @param array<string, ActiveRow> $obsazene
     * @return array<int, int>
     */
    private function pravaDrzitelu(array $obsazene): array {
        $povoleni = [];
        $cizi = [];
        $pravaAp = [];
        $podpora = $this->getUser()->isInRole('EXTSUPPORT');
        foreach ($obsazene as $blok) {
            $clen = $blok->Uzivatel_id !== null;
            $ap = $clen ? $blok->Uzivatel->Ap : $blok->Ap;
            $id = $blok->Uzivatel_id ?? $blok->Ap_id;
            $pravaAp[$ap->id] ??= $this->smiUpravitPrefixyOblasti($ap->Oblast_id);
            if ($pravaAp[$ap->id] || ($clen && $podpora)) {
                $povoleni[$id] = $id;
            } elseif ($clen) {
                $cizi[$id] = $id;
            }
        }
        if ($cizi === []) {
            return $povoleni;
        }
        $oblasti = $this->spravci->getOblastiSpravce($this->getIdentity()->getUid());
        return $povoleni + $this->ipv6->drziteleVCizichSubnetech(array_values($cizi), array_column($oblasti, 'id'));
    }
}
