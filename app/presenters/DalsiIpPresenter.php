<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Components\AppGrid;
use App\Model;
use Nette\Application\UI\Form;
use Nette\Database\Table\ActiveRow;
use Nette\Database\Table\Selection;
use Nette\Utils\Html;

/**
 * Evidence dalších IP adres: adresy serverů a služeb, které nepatří účastníkovi ani AP, a jejich účel.
 */
class DalsiIpPresenter extends BasePresenter
{
    private const FORMAT_CASU = 'j. n. Y H:i';

    /** Adresa z horního hledání; null, když stránka ukazuje celou evidenci. */
    private ?string $hledanaAdresa = null;

    /** Záznam, který akce edit upravuje a akce delete maže; null u nového záznamu. */
    private ?ActiveRow $zaznam = null;

    public function __construct(
        private readonly Model\DalsiIPAdresa $dalsiIpAdresa,
        private readonly Model\IPAdresa $ipAdresa,
    ) {
        parent::__construct();
    }

    /**
     * Hledaná adresa je argument akce, aby ji nesly i odkazy a formuláře tabulky: filtr, řazení a stránka.
     * Odkaz na pojmenovanou akci ji nenese, takže hledání končí odchodem ze stránky.
     */
    public function actionDefault(?string $search = null): void {
        $adresa = self::oriznoutRadek($search);
        $this->hledanaAdresa = $adresa === '' ? null : $adresa;
    }

    public function renderDefault(): void {
        $this->template->smiUpravovat = $this->smiUpravovat();
        $this->template->hledanaAdresa = $this->hledanaAdresa;
        $this->template->pocetZaznamu = $this->zaznamy()->count('*');
    }

    public function actionEdit(?string $ip = null): void {
        $this->vyzadujOpravneni($this->smiUpravovat());
        $this->zaznam = $this->maVyplnenyParametr('id') ? $this->zaznamZAdresy() : null;
        $this->formular()->setDefaults($this->zaznam !== null
            ? ['ip_adresa' => $this->zaznam->ip_adresa, 'ucel' => $this->zaznam->ucel]
            : ['ip_adresa' => self::oriznoutRadek($ip)]);
    }

    public function renderEdit(): void {
        $this->template->zaznam = $this->zaznam;
    }

    public function actionDelete(): void {
        $this->vyzadujOpravneni($this->smiUpravovat());
        $this->zaznam = $this->zaznamZAdresy();
        $this->getComponent('smazatForm')->setDefaults(['otisk' => $this->dalsiIpAdresa->otisk($this->zaznam)]);
    }

    public function renderDelete(): void {
        $this->template->zaznam = $this->zaznam;
    }

    protected function createComponentGrid(string $name): AppGrid {
        $grid = new AppGrid($this, $name);
        $grid->setModel($this->zaznamy());
        $grid->setDefaultPerPage(100);
        $grid->setDefaultSort(['ip_adresa' => 'ASC']);

        // Řadí se podle číselné hodnoty adresy, ne podle textu: 192.0.2.9 patří před 192.0.2.10. Filtr hledá v textu adresy.
        $grid->addColumnText('ip_adresa', 'IP adresa')
            ->setColumn('INET_ATON(ip_adresa)')
            ->setCustomRender(fn (ActiveRow $zaznam): Html => $this->odkazNaSubnet($zaznam->ip_adresa))
            ->setSortable()
            ->setFilterText()
            ->setColumn('ip_adresa');
        $grid->addColumnText('ucel', 'Účel')->setSortable()->setFilterText();
        $grid->addColumnText('zmenil', 'Změnil')
            ->setCustomRender(fn (ActiveRow $zaznam): Html => $this->odkazNaAutora($zaznam));
        $grid->addColumnDate('zmeneno', 'Změněno', self::FORMAT_CASU)->setSortable();

        if ($this->smiUpravovat()) {
            $this->pridatAkci($grid, 'edit', 'Upravit', 'pencil');
            $this->pridatAkci($grid, 'delete', 'Smazat', 'trash-o');
        }
        return $grid;
    }

    /** Akce řádku jako tlačítko s ikonou; Grido by ji samo vypsalo jako holý odkaz. */
    private function pridatAkci(AppGrid $grid, string $akce, string $popisek, string $ikona): void {
        $grid->addActionHref($akce, $popisek)->setCustomRender(
            static fn (ActiveRow $zaznam, Html $odkaz): Html => $odkaz
                ->appendAttribute('class', 'btn btn-default btn-xs')
                ->setHtml(Html::el('i')->setClass('fa fa-' . $ikona)->setAttribute('aria-hidden', 'true'))
                ->addText(' ' . $popisek),
        );
    }

    protected function createComponentDalsiIpForm(): Form {
        $form = new Form($this, 'dalsiIpForm');
        $form->addText('ip_adresa', 'IP adresa', 20)
            ->setRequired('Vyplňte IP adresu.')
            ->setHtmlAttribute('placeholder', 'například 192.0.2.10');
        $form->addText('ucel', 'Účel', 60)
            ->setRequired('Vyplňte účel, ať je zřejmé, k čemu adresa slouží.')
            ->addRule(Form::MaxLength, 'Účel může mít nejvýše %d znaků. Zkraťte ho.', Model\DalsiIPAdresa::MAX_DELKA_UCELU)
            ->setHtmlAttribute('placeholder', 'například Server dohledu sítě');
        $form->addSubmit('save', 'Uložit')->setHtmlAttribute('class', 'btn btn-primary');
        $form->onValidate[] = [$this, 'validateDalsiIpForm'];
        $form->onSuccess[] = [$this, 'dalsiIpFormSucceded'];
        return $form;
    }

    /**
     * Pole jsou jednořádková, Nette je proto předává bez mezer na okrajích: kontroluje se, co se uloží.
     * Formulář odpovídá na každé akci presenteru, oprávnění proto hlídá už kontrola, ne jen akce edit.
     * @param \stdClass&object{ip_adresa: string, ucel: string} $values
     */
    public function validateDalsiIpForm(Form $form, \stdClass $values): void {
        $this->vyzadujOpravneni($this->smiUpravovat());
        // Sloupce auditního logu jsou v tříbajtovém utf8 a emoji by neuložily.
        if (Model\TextProSloupceUtf8::lzePorovnat($values->ucel) === false) {
            $form->addError('Účel obsahuje znak, který evidence neumí uložit (například emoji). Smažte ho.');
        }
        $adresa = $values->ip_adresa;
        if ($adresa === '') {
            return;
        }
        if ($this->ipAdresa->validateIP($adresa) === false) {
            $form->addError('IP adresa ' . $adresa . ' není platná IPv4 adresa. Zadejte ji ve tvaru 192.0.2.10.');
            return;
        }
        $vEvidenci = $this->dalsiIpAdresa->najdiPodleAdresy($adresa);
        if ($vEvidenci !== null && $vEvidenci->id !== $this->zaznam?->id) {
            $form->addError('IP adresa ' . $adresa . ' v evidenci už je. Najdete ji horním hledáním a účel upravíte u jejího záznamu.');
        }
        if ($this->ipAdresa->findIp(['ip_adresa' => $adresa]) !== null) {
            $form->addError('IP adresa ' . $adresa . ' je už zapsaná u účastníka nebo AP. Najdete ji horním hledáním.');
        }
    }

    /** @param \stdClass&object{ip_adresa: string, ucel: string} $values */
    public function dalsiIpFormSucceded(Form $form, \stdClass $values): void {
        $this->vyzadujOpravneni($this->smiUpravovat());
        if ($this->zaznam === null) {
            $this->dalsiIpAdresa->zapis($values->ip_adresa, $values->ucel);
        } else {
            $this->dalsiIpAdresa->zmen($this->zaznam, $values->ip_adresa, $values->ucel);
        }
        $this->flashMessage('IP adresa ' . $values->ip_adresa . ' je zapsaná v evidenci.', 'success');
        $this->redirect('default', ['id' => null]);
    }

    /** Skryté pole nese otisk záznamu, jak ho stránka ukázala: potvrzení platí jen pro tento stav záznamu. */
    protected function createComponentSmazatForm(): Form {
        $form = new Form($this, 'smazatForm');
        $form->addHidden('otisk');
        $form->addSubmit('smazat', 'Smazat')->setHtmlAttribute('class', 'btn btn-danger');
        $form->onSuccess[] = [$this, 'smazatFormSucceded'];
        return $form;
    }

    /** @param \stdClass&object{otisk: string} $values */
    public function smazatFormSucceded(Form $form, \stdClass $values): void {
        $this->vyzadujOpravneni($this->smiUpravovat());
        $zaznam = $this->zaznam ?? $this->zaznamZAdresy();
        if ($values->otisk !== $this->dalsiIpAdresa->otisk($zaznam)) {
            $this->flashMessage('Záznam se mezitím změnil. Zkontrolujte ho a smazání potvrďte znovu.', 'warning');
            $this->redirect('delete', ['id' => $zaznam->id]);
        }
        $adresa = $zaznam->ip_adresa;
        $this->dalsiIpAdresa->smaz($zaznam);
        $this->flashMessage('IP adresa ' . $adresa . ' je z evidence smazaná.', 'success');
        $this->redirect('default', ['id' => null]);
    }

    private function smiUpravovat(): bool {
        return $this->dalsiIpAdresa->smiUpravovat($this->getUser());
    }

    private function formular(): Form {
        return $this->getComponent('dalsiIpForm');
    }

    /** @return Selection<ActiveRow> */
    private function zaznamy(): Selection {
        $zaznamy = $this->dalsiIpAdresa->findAll();
        return $this->hledanaAdresa === null ? $zaznamy : $zaznamy->where('ip_adresa', $this->hledanaAdresa);
    }

    /** Záznam podle id z adresy stránky. Když už v evidenci není, vrátí uživatele do evidence. */
    private function zaznamZAdresy(): ActiveRow {
        $zaznam = $this->id === null ? null : $this->dalsiIpAdresa->find($this->id);
        if ($zaznam === null) {
            $this->flashMessage('Záznam v evidenci už není. Někdo ho nejspíš smazal.', 'danger');
            $this->redirect('default', ['id' => null]);
        }
        return $zaznam;
    }

    private function odkazNaSubnet(string $adresa): Html {
        return Html::el('a')->setHref($this->getSubnetLinkFromIpAddress($adresa))->setText($adresa)
            ->setTitle('Zobrazit adresu v přehledu IP subnetu');
    }

    private function odkazNaAutora(ActiveRow $zaznam): Html {
        $autor = $zaznam->ref('Uzivatel', 'zmenil_Uzivatel_id');
        if ($autor === null) {
            return Html::el('span')->setClass('text-muted')->setText('neznámý');
        }
        return Html::el('a')->setHref($this->link('Uzivatel:show', ['id' => $autor->id]))->setText($autor->nick);
    }
}
