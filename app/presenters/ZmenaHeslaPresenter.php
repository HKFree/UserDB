<?php

declare(strict_types=1);

namespace App\Presenters;

use App\Services\MailService;
use App\Services\ZmenaHesla;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\TextInput;
use Nette\Mail\SendException;

final class ZmenaHeslaPresenter extends BasePresenter
{
    public function __construct(
        private readonly ZmenaHesla $zmenaHesla,
        private readonly MailService $mailService,
    ) {
        parent::__construct();
    }

    public function actionDefault(): void {
        $this->vyzadujOpravneni($this->getUser()->isLoggedIn());
    }

    protected function createComponentHesloForm(): Form {
        $form = new Form();
        $form->setMethod(Form::Post);
        $form->addPassword('soucasne', 'Současné heslo')
            ->setHtmlAttribute('autocomplete', 'current-password')
            ->setRequired('Zadejte současné heslo.');
        $form->addPassword('nove', 'Nové heslo')
            ->setHtmlAttribute('autocomplete', 'new-password')
            ->setHtmlAttribute('aria-describedby', 'delka-hesla')
            ->setRequired('Zadejte nové heslo.');
        $form->addPassword('znovu', 'Nové heslo znovu')
            ->setHtmlAttribute('autocomplete', 'new-password')
            ->setRequired('Zadejte nové heslo ještě jednou.');
        // DataLine ořezává mezery. U hesla jsou součástí hodnoty i na okrajích.
        $form->onAnchor[] = static function (Form $form): void {
            if ($form->isSubmitted() === false) {
                return;
            }
            foreach ($form->getControls() as $pole) {
                if ($pole instanceof TextInput) {
                    $pole->setValue($form->getHttpData(Form::DataText, $pole->getHtmlName()));
                }
            }
        };
        $form->addSubmit('save', 'Změnit heslo');
        $form->onSuccess[] = $this->hesloFormSucceded(...);
        return $form;
    }

    public function hesloFormSucceded(Form $form): void {
        $this->vyzadujOpravneni($this->getUser()->isLoggedIn());
        $data = $form->getValues();
        // Pravidlo Form::Length přidává maxlength a prohlížeč by delší heslo při vložení zkrátil.
        $delka = mb_strlen($data->nove, 'UTF-8');
        if ($delka < 12 || $delka > 50) {
            $form->addError('Zadejte nové heslo o délce 12 až 50 znaků.');
            return;
        }
        // Sloupec Uzivatel.heslo používá utf8mb3.
        if (preg_match('/[\x{10000}-\x{10FFFF}\r\n]/u', $data->nove) !== 0) {
            $form->addError('Heslo obsahuje nepodporované znaky. Vynechte emoji a konce řádků.');
            return;
        }
        if ($data->nove !== $data->znovu) {
            $form->addError('Nová hesla se neshodují. Zadejte stejné heslo do obou polí.');
            return;
        }

        $ucet = $this->zmenaHesla->zmen($this->getIdentity()->getUid(), $data->soucasne, $data->nove);
        if ($ucet === null) {
            $form->addError('Současné heslo není správné. Zadejte ho znovu.');
            return;
        }

        $this->flashMessage('Heslo bylo úspěšně změněno. Změna se do ostatních služeb HKFree promítne s krátkým zpožděním.', 'success');
        try {
            $odeslano = $this->mailService->oznamZmenuHesla($ucet, $this->getHttpRequest()->getRemoteAddress())->odeslano();
        } catch (SendException) {
            $odeslano = false;
        }
        if ($odeslano === false) {
            $this->flashMessage('Oznámení o změně hesla se nepodařilo odeslat. Zkontrolujte svou hlavní e-mailovou adresu v profilu.', 'warning');
        }
        $this->redirect('Homepage:default', ['id' => null]);
    }
}
