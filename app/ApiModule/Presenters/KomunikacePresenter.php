<?php

namespace App\ApiModule\Presenters;

use App\Services\SmsSenderException;
use Nette\Application\Responses\JsonResponse;

class KomunikacePresenter extends ApiPresenter
{
    private \App\Model\Komunikace $komunikace;
    private \App\Model\Uzivatel $uzivatel;

    public function __construct(\App\Model\Komunikace $komunikace, \App\Model\Uzivatel $uzivatel) {
        parent::__construct();
        $this->komunikace = $komunikace;
        $this->uzivatel = $uzivatel;
    }

    public function renderDefault(): void {
        $this->sendResponse(new JsonResponse(['result' => 'Method not implemented', 'resultNumeric' => -1]));
    }

    public function actionSendSMS(): void {
        parent::forceMethod("POST");

        $uid = $this->getHttpRequest()->getPost("uid");
        $text = $this->getHttpRequest()->getPost("text");

        $u = $this->uzivatel->getUzivatel($uid);
        if ($u === null) {
            $this->sendResponse(new JsonResponse(['result' => 'User ID not found', 'resultNumeric' => -2, 'serverTime' => date("c")]));
        }

        parent::checkApID($u->Ap->id);

        if ($this->komunikace->maValidniCislo($u->id) === false) {
            $this->sendResponse(new JsonResponse(['result' => 'User doesnt have valid number', 'resultNumeric' => -4, 'serverTime' => date("c")]));
        }

        try {
            $this->komunikace->posliSMS([$u->id], $text);
        } catch (SmsSenderException) {
            $this->sendResponse(new JsonResponse([
                'result' => 'SMS send failed',
                'resultNumeric' => -3,
                'reason' => 'Could not submit the message to the SMS gateway.',
                'serverTime' => date('c'),
            ]));
        }

        $this->sendResponse(new JsonResponse(['result' => 'OK', 'resultNumeric' => 1]));
    }
}
