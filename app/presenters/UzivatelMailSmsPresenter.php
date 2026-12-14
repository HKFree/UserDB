<?php

namespace App\Presenters;

use App\Model;
use App\Services;
use Nette\Application\UI\Form;
use Nette\Database\Table\ActiveRow;
use Nette\Database\Table\Selection;
use Nette\Mail\Message;
use Nette\Utils\ArrayHash;
use App\Services\SmsSenderException;

/**
 * Uzivatel presenter.
 */
class UzivatelMailSmsPresenter extends UzivatelPresenter
{
    // Hodnoty pole Odesílatel ve formulářích e-mailu.
    private const ODESILATEL_SPRAVCE = 0;
    private const ODESILATEL_OBLAST = 1;

    private Model\Uzivatel $uzivatel;
    private Model\AP $ap;
    private Model\Komunikace $komunikace;

    public function __construct(
        Model\Uzivatel $uzivatel,
        Model\AP $ap,
        Model\Komunikace $k,
        Services\MailService $mailsvc,
        Services\CryptoSluzba $cryptosvc,
        Model\PovoleneSMTP $alowedSMTP,
        Model\DNat $dnat,
        Model\Parameters $parameters,
        Model\Smlouva $smlouva,
        Services\SmlouvaStavSluzba $smlouvaStavSluzba,
        Model\SpravceOblasti $prava,
        Model\CestneClenstviUzivatele $cc,
        Model\TypPravniFormyUzivatele $typPravniFormyUzivatele,
        Model\TypClenstvi $typClenstvi,
        Model\ZpusobPripojeni $zpusobPripojeni,
        Model\TechnologiePripojeni $technologiePripojeni,
        Model\IPAdresa $ipAdresa,
        Model\TypZarizeni $typZarizeni,
        Model\Log $log,
        Model\IdsConnector $idsConnector,
        Model\AplikaceToken $aplikaceToken,
        Model\Stitek $stitek,
        Model\StitekUzivatele $stitkyUzivatele,
    ) {
        parent::__construct(
            mailsvc: $mailsvc,
            cryptosvc: $cryptosvc,
            alowedSMTP: $alowedSMTP,
            dnat: $dnat,
            parameters: $parameters,
            smlouva: $smlouva,
            smlouvaStavSluzba: $smlouvaStavSluzba,
            prava: $prava,
            cc: $cc,
            typPravniFormyUzivatele: $typPravniFormyUzivatele,
            typClenstvi: $typClenstvi,
            zpusobPripojeni: $zpusobPripojeni,
            technologiePripojeni: $technologiePripojeni,
            uzivatel: $uzivatel,
            ipAdresa: $ipAdresa,
            typZarizeni: $typZarizeni,
            log: $log,
            idsConnector: $idsConnector,
            aplikaceToken: $aplikaceToken,
            stitek: $stitek,
            stitkyUzivatele: $stitkyUzivatele,
        );
        $this->uzivatel = $uzivatel;
        $this->ap = $ap;
        $this->komunikace = $k;
    }

    /** E-mail a SMS členovi posílá správce jeho AP */
    private function smiPsatClenovi(): bool {
        $uzivatel = $this->uzivatel->getUzivatel($this->getParameter('id'));
        return $uzivatel !== null && $this->ap->canViewOrEditAP($uzivatel->Ap_id, $this->getUser());
    }

    /** E-mail a SMS všem členům AP posílá správce AP */
    private function smiPsatCelemuAp(): bool {
        return $this->ap->getAP($this->getParameter('id')) !== null && $this->ap->canViewOrEditAP($this->getParameter('id'), $this->getUser());
    }

    private function prihlasenySpravce(): ActiveRow {
        $so = $this->uzivatel->getUzivatel($this->getIdentity()->getUid());
        if ($so === null) {
            $this->error('Přihlášený uživatel nebyl nalezen.');
        }
        return $so;
    }

    /**
     * Nabídka pole Odesílatel. Vlastní adresu správce obsahuje, jen když je platná.
     * @return array<int, string|null>
     */
    private function odesilatele(?string $adresaOblasti): array {
        $so = $this->prihlasenySpravce();
        $adresy = [self::ODESILATEL_OBLAST => $adresaOblasti];
        if ($this->maPlatnyEmail($so)) {
            $adresy = [self::ODESILATEL_SPRAVCE => $so->jmeno.' '.$so->prijmeni.' <'.$so->email.'>'] + $adresy;
        }
        return $adresy;
    }

    /** Volbu mimo nabídku formulář odmítne, vlastní adresa správce sem proto dojde jen platná. */
    private function nastavOdesilatele(Message $mail, int|string|null $volba, string $adresaOblasti): void {
        if ($volba === self::ODESILATEL_SPRAVCE) {
            $so = $this->prihlasenySpravce();
            $mail->setFrom($so->email, $so->jmeno.' '.$so->prijmeni);
        } else {
            $mail->setFrom($adresaOblasti);
        }
    }

    /** Šablona správci vysvětlí, proč v poli Odesílatel chybí jeho vlastní adresa, a kde ji opravit. */
    private function predejStavOdesilatele(): void {
        $so = $this->uzivatel->getUzivatel($this->getIdentity()->getUid());
        $neplatny = $so !== null && $this->maPlatnyEmail($so) === false;
        $this->template->odesilatelNeplatny = $neplatny;
        $this->template->editaceOdesilatele = $neplatny && $this->smiUpravitUzivatele($so) ? $so->id : null;
    }

    public function renderEmail(): void {
        $uzivatel = $this->uzivatel->getUzivatel($this->getParameter('id'));
        $this->template->canViewOrEdit = $this->smiPsatClenovi();
        $this->template->u = $uzivatel;
        $this->template->emailPlatny = $uzivatel !== null && $this->maPlatnyEmail($uzivatel);
        $this->template->emailOznacenyNeplatny = $uzivatel !== null && (int) $uzivatel->email_invalid === 1;
        $this->predejStavOdesilatele();
    }

    protected function createComponentEmailForm(): Form {
        $form = new Form($this, "emailForm");
        $form->addHidden('id');

        $user = $this->uzivatel->getUzivatel($this->getParameter('id'));
        if ($user === null) {
            $this->error('Účastník nebyl nalezen.');
        }
        $odesilatele = $this->odesilatele('oblast'.$user->Ap->Oblast_id.'@hkfree.org');
        $form->addSelect('from', 'Odesílatel', $odesilatele)->setDefaultValue(array_key_first($odesilatele));

        // Zakázané pole prohlížeč neposílá; hodnotu proto dostane i formulář vrácený s chybou.
        $form->addText('email', 'Příjemce', 70)->setDisabled(true)->setDefaultValue($user->email);
        $form->addText('subject', 'Předmět', 70)->setRequired('Zadejte předmět');
        $form->addTextArea('message', 'Text', 72, 10);

        $form->addSubmit('send', 'Odeslat')->setAttribute('class', 'btn btn-success btn-xs btn-white');

        $form->onSuccess[] = array($this, 'emailFormSucceded');

        $submitujeSe = ($form->isAnchored() && $form->isSubmitted() !== false);
        if ($this->maVyplnenyParametr('id') && $submitujeSe === false) {
            $form->setValues($user);
            $form->setDefaults(array(
                    'from' => array_key_first($odesilatele),
                    'subject' => 'Zpráva od správce sítě hkfree.org',
                ));
        }

        return $form;
    }

    /** @param ArrayHash<mixed> $values */
    public function emailFormSucceded(Form $form, ArrayHash $values): void {
        $this->vyzadujOpravneni($this->smiPsatClenovi());
        $idUzivatele = $values->id;

        $user = $this->uzivatel->getUzivatel($this->getParameter('id'));
        if ($user === null) {
            $this->error('Účastník nebyl nalezen.');
        }
        if ($this->maPlatnyEmail($user) === false) {
            // Stránka místo formuláře vypíše, že člen platnou adresu nemá.
            return;
        }

        $mail = new Message();
        $this->nastavOdesilatele($mail, $values->from, 'oblast'.$user->Ap->Oblast_id.'@hkfree.org');
        $mail->addTo($user->email)
            ->setSubject($values->subject)
            ->setBody($values->message);

        $this->mailService->odesliUcastnikum($mail, [$user->id => $user->email]);

        $this->flashMessage('E-mail byl odeslán.');

        $this->redirect('Uzivatel:show', array('id' => $idUzivatele));
    }

    public function renderEmailall(): void {
        $ap = $this->ap->getAP($this->getParameter('id'));
        $this->template->canViewOrEdit = $this->smiPsatCelemuAp();
        $this->template->ap = $ap;
        $this->template->vyrazeniClenove = $ap !== null && $this->template->canViewOrEdit ? $this->clenoveApSOznacenouAdresou($ap) : [];
        $this->predejStavOdesilatele();
    }

    protected function createComponentEmailallForm(): Form {
        $ap = $this->apProZpravu();
        $form = new Form($this, "emailallForm");
        $form->addHidden('id', $ap->id);
        $oblastMail = 'oblast'.$ap->Oblast_id.'@hkfree.org';
        $odesilatele = $this->odesilatele($oblastMail);
        $form->addSelect('from', 'Odesílatel', $odesilatele)->setDefaultValue(array_key_first($odesilatele));

        $adresy = $this->pridejPrijemce($form, $ap, sms: false);
        $form->addText('subject', 'Předmět', 70)->setRequired('Zadejte předmět')
            ->setDefaultValue('Zpráva od správce sítě hkfree.org');
        $form->addTextArea('message', 'Text', 72, 10);

        $form->addSubmit('send', 'Odeslat')->setAttribute('class', 'btn btn-success btn-xs btn-white');

        $form->onSuccess[] = fn (Form $form, ArrayHash $values) => $this->emailallFormSucceded($values, $adresy, $oblastMail);

        return $form;
    }

    private function apProZpravu(): ActiveRow {
        $ap = $this->ap->getAP($this->getParameter('id'));
        if ($ap === null) {
            $this->error('AP nebylo nalezeno.');
        }
        $this->vyzadujOpravneni($this->ap->canViewOrEditAP($ap->id, $this->getUser()));
        return $ap;
    }

    /**
     * Našeptávač hledá ve stejném seznamu, ze kterého formulář při POST znovu ověří výběr.
     * @return array<int, string> Kontakty podle ID člena.
     */
    private function pridejPrijemce(Form $form, ActiveRow $ap, bool $sms): array {
        $clenove = $this->aktivniClenoveAp($ap)->order('prijmeni, jmeno, id');
        if ($sms === false) {
            $clenove->where('email_invalid', 0);
        }
        $nabidka = $kontakty = $jmena = [];
        foreach ($clenove as $clen) {
            $platny = $sms ? $this->komunikace->jePlatneCisloProSms($clen->telefon ?? '') : $this->maPlatnyEmail($clen);
            if ($platny === false) {
                continue;
            }
            $kontakt = $sms ? $clen->telefon : $clen->email;
            $kontakty[$clen->id] = $kontakt;
            $jmena[$clen->id] = trim($clen->jmeno . ' ' . $clen->prijmeni);
            $nabidka[$clen->id] = $jmena[$clen->id] . ' (' . $kontakt . ')';
        }
        $prijemci = $form->addMultiSelect('prijemci', 'Příjemci', $nabidka, 8)
            ->setHtmlAttribute('class', 'ap-recipients')
            ->setOptionAttribute('data-name:', $jmena)
            ->setOptionAttribute('data-contact:', $kontakty)
            ->setDefaultValue(array_keys($nabidka));

        $form->onValidate[] = static function (Form $form) use ($prijemci, $sms): void {
            // Nette vynechá vnořená pole už při načtení a cizí ID při getValue().
            $data = $form->getHttpData();
            $odeslane = is_array($data) ? $data['prijemci'] ?? [] : [];
            if (is_array($odeslane) === false || array_filter($odeslane, 'is_scalar') !== $odeslane
                || count($prijemci->getRawValue()) !== count($prijemci->getValue())) {
                $prijemci->addError('Některé příjemce už nelze vybrat. Zkontrolujte výběr příjemců a odešlete zprávu znovu.');
            } elseif ($prijemci->getValue() === []) {
                $prijemci->addError('Vyberte alespoň jednoho příjemce.');
                if ($prijemci->getItems() === []) {
                    $kontakt = $sms ? 'platné české telefonní číslo' : 'platnou e-mailovou adresu';
                    $form->addError('V AP není nikdo, komu by zpráva přišla. Žádný aktivní člen nemá ' . $kontakt . '.');
                }
            }
        };
        return $kontakty;
    }

    /**
     * Aktivní členové AP, kterým hromadný e-mail nepřijde, protože mají adresu označenou jako neplatnou.
     * @return list<ActiveRow>
     */
    private function clenoveApSOznacenouAdresou(ActiveRow $ap): array {
        return array_values($this->aktivniClenoveAp($ap)->where('email_invalid', 1)->order('id')->fetchAll());
    }

    /** @return Selection<ActiveRow> */
    private function aktivniClenoveAp(ActiveRow $ap): Selection {
        return $ap->related('Uzivatel.Ap_id')->where(Model\Uzivatel::AKTIVNI_CLEN);
    }

    /**
     * @param ArrayHash<mixed> $values
     * @param array<int, string> $adresy
     */
    public function emailallFormSucceded(ArrayHash $values, array $adresy, string $oblastMail): void {
        $this->vyzadujOpravneni($this->smiPsatCelemuAp());

        $mail = new Message();
        $this->nastavOdesilatele($mail, $values->from, $oblastMail);
        $mail->setSubject($values->subject)
            ->setBody($values->message);

        $adresati = array_intersect_key($adresy, array_flip($values->prijemci));
        foreach ($adresati as $email) {
            $mail->addBcc($email);
        }

        $this->mailService->odesliUcastnikum($mail, $adresati);

        $this->flashMessage('E-mail byl odeslán.');

        $this->redirect('UzivatelList:list', array('id' => $this->getParameter('id')));
    }

    public function renderSms(): void {
        $this->template->canViewOrEdit = $this->smiPsatClenovi();
        $this->template->uziv = $this->uzivatel->getUzivatel($this->getParameter('id'));
    }

    protected function createComponentSmsForm(): Form {
        $form = new Form($this, "smsForm");
        $form->addHidden('id');

        $form->addText('komu', 'Příjemce', 20)->setDisabled(true);
        $form->addTextArea('message', 'Text', 72, 10);

        $user = $this->uzivatel->getUzivatel($this->getParameter('id'));
        if ($user === null) {
            $this->error('Účastník nebyl nalezen.');
        }

        if (in_array($user->telefon ?? null, [null, '', '0'], true) === false && $user->telefon !== 'missing') {
            $form->addSubmit('send', 'Odeslat')->setAttribute('class', 'btn btn-success btn-xs btn-white');
            $form->onSuccess[] = array($this, 'smsFormSucceded');
        }

        $submitujeSe = ($form->isAnchored() && $form->isSubmitted() !== false);
        if ($this->maVyplnenyParametr('id') && $submitujeSe === false) {
            $form->setValues($user);
            $form->setDefaults(array(
                    'komu' => $user->telefon
                ));
        }

        return $form;
    }

    /** @param ArrayHash<mixed> $values */
    public function smsFormSucceded(Form $form, ArrayHash $values): void {
        $this->vyzadujOpravneni($this->smiPsatClenovi());
        $user = $this->uzivatel->getUzivatel($this->getParameter('id'));
        if ($user === null) {
            $this->error('Účastník nebyl nalezen.');
        }

        $this->sendSMSAndValidate([$user->id => $user->telefon ?? ''], $values->message);

        $this->redirect('Uzivatel:show', array('id' => $this->getParameter('id')));
    }

    public function renderSmsall(): void {
        $this->template->canViewOrEdit = $this->smiPsatCelemuAp();
        $this->template->ap = $this->ap->getAP($this->getParameter('id'));
    }

    protected function createComponentSmsallForm(): Form {
        $ap = $this->apProZpravu();
        $form = new Form($this, "smsallForm");
        $form->addHidden('id', $ap->id);

        $telefony = $this->pridejPrijemce($form, $ap, sms: true);
        $form->addTextArea('message', 'Text', 72, 10);

        $form->addSubmit('send', 'Odeslat')->setAttribute('class', 'btn btn-success btn-xs btn-white');

        $form->onSuccess[] = fn (Form $form, ArrayHash $values) => $this->smsallFormSucceded($values, $telefony);

        return $form;
    }

    /**
     * @param ArrayHash<mixed> $values
     * @param array<int, string> $telefony
     */
    public function smsallFormSucceded(ArrayHash $values, array $telefony): void {
        $this->vyzadujOpravneni($this->smiPsatCelemuAp());
        $vybrane = array_intersect_key($telefony, array_flip($values->prijemci));
        $this->sendSMSAndValidate($vybrane, $values->message);

        $this->redirect('UzivatelList:list', array('id' => $this->getParameter('id')));
    }

    /** @param array<int, string> $telefony Čísla podle ID účastníka. */
    private function sendSMSAndValidate(array $telefony, string $message): void {
        try {
            $pocetCisel = $this->komunikace->posliSmsNaCislaPodleUid($telefony, $message);
            $this->flashMessage('SMS byla odeslána na ' . $pocetCisel . ' čísel.');
        } catch (SmsSenderException $e) {
            $this->flashMessage('SMS nebyla odeslána. ' . $e->getMessage(), "danger");
        }
    }
}
