<?php

namespace App\Presenters;

use Nette;
use App\Model;
use Nette\Application\UI\Form;
use Nette\Forms\Container;
use Nette\Utils\Html;
use Tracy\Debugger;
use Nette\Utils\Validators;
use Nette\Utils\Strings;

/**
 * Subnet presenter.
 */
class SubnetPresenter extends BasePresenter
{
    private Model\IPAdresa $ipAdresa;
    private Model\AP $ap;
    private Model\Subnet $subnet;
    private Model\DalsiIPAdresa $dalsiIpAdresa;

    public function __construct(Model\Subnet $subnet, Model\IPAdresa $ipAdresa, Model\AP $ap, Model\DalsiIPAdresa $dalsiIpAdresa) {
        parent::__construct();
        $this->ipAdresa = $ipAdresa;
        $this->ap = $ap;
        $this->subnet = $subnet;
        $this->dalsiIpAdresa = $dalsiIpAdresa;
    }

    public function renderOverview(): void {
        if ($this->maVyplnenyParametr('id')) {
            $targetSubnet = $this->getParameter('id');
            if (substr($targetSubnet, -1) !== ".") {
                $targetSubnet .= ".";
            }

            $existujici = $this->subnet->getSeznamSubnetuZacinajicich($targetSubnet);
            //\Tracy\Debugger::barDump($existujici);

            $networks = array();
            $captions = array();
            foreach ($existujici as $snet) {
                $out = $this->subnet->parseSubnet($snet->subnet);
                list($a, $b, $c, $d) = explode(".", $out["network"]);
                $networks[$d] = 1 << (32 - (float) $out["cidr"]); //calculates number of ips in cidr
                $captions[$d] = $snet->popis;
            }

            //\Tracy\Debugger::barDump($networks);
            $this->template->prefix = $targetSubnet;
            $this->template->networks = $networks;
            $this->template->captions = $captions;
        } else {
            $this->flashMessage("Nebyl vybrán subnet.", "danger");
            $this->redirect("Homepage:default", array("id" => null)); // a přesměrujeme
        }
    }

    public function renderDetail(): void {
        if ($this->maVyplnenyParametr('id')) {
            $targetSubnet = $this->getParameter('id');
            if (substr($targetSubnet, -1) !== ".") {
                $targetSubnet .= ".";
            }

            $existujiciSubnety = $this->subnet->getSeznamSubnetuZacinajicich($targetSubnet);

            $networks = array();
            $gateways = array();
            foreach ($existujiciSubnety as $snet) {
                $out = $this->subnet->parseSubnet($snet->subnet);
                list($a, $b, $c, $d) = explode(".", $out["network"]);
                $networks[$d] = array(
                    'ips' => 1 << (32 - (float) $out["cidr"]), //calculates number of ips in cidr
                    'cidr' => $out['cidr'],
                    'popis' => $snet->popis,
                    'subnet' => $snet->subnet,
                );
                $gateways[$snet->gateway] = 1;
            }

            $existujiciIP = $this->ipAdresa->getSeznamIPAdresZacinajicich($targetSubnet);
            $dalsiIP = $this->dalsiIpAdresa->najdiZacinajici($targetSubnet);

            $adresyTab = Html::el('table')->setClass('table table-striped');

            $this->ipAdresa->addIPTableHeader($adresyTab, false, true);

            $lastindex = 0;
            $lastlenght = 0;

            for ($i = 0; $i < 256; $i++) {
                $ipAdresa = $targetSubnet.$i;
                $ipAdresaTitle = $ipAdresa;
                if (array_key_exists($ipAdresa, $gateways)) {
                    $ipAdresaTitle .= ' (GW)';
                }
                $tr = null;

                $networkBroadcastAddrClass = '';
                if (array_key_exists($i, $networks)) {
                    $networkBroadcastAddrClass = 'danger subnet-ip-network-row';
                } elseif ($i === ($lastindex + $lastlenght - 1)) {
                    $networkBroadcastAddrClass = 'danger subnet-ip-broadcast-row';
                }

                if (array_key_exists($ipAdresa, $existujiciIP)) {
                    $ip = $existujiciIP[$ipAdresa];
                    list($a, $b, $c, $d) = explode(".", $ip->ip_adresa);
                    $uzivatel = $ip->ref('Uzivatel');
                    if ($uzivatel !== null) {
                        $subnetInfo = array(
                            'type' => 'Uzivatel',
                            'id' => $uzivatel->id,
                            'nick' => $uzivatel->nick,
                            'canViewOrEdit' => $this->ap->canViewOrEditAP($uzivatel->Ap_id, $this->getUser()),
                            'link' => $this->link('Uzivatel:show', array('id' => $uzivatel->id)).'#ip'.$ipAdresa,
                            'editLink' => $this->link('Uzivatel:edit', array('id' => $uzivatel->id)).'#ip'.$ipAdresa,
                            'rowClass' => $networkBroadcastAddrClass,
                            'ipTitle' => $ipAdresaTitle,
                        );
                    } elseif (($ap = $ip->ref('Ap')) !== null) {
                        $subnetInfo = array(
                            'type' => 'Ap',
                            'id' => $ap->id,
                            'jmeno' => $ap->jmeno,
                            'canViewOrEdit' => $this->ap->canViewOrEditAP($ap->id, $this->getUser()),
                            'link' => $this->link('Ap:show', array('id' => $ap->id)).'#ip'.$ipAdresa,
                            'editLink' => $this->link('Ap:edit', array('id' => $ap->id)).'#ip'.$ipAdresa,
                            'rowClass' => $networkBroadcastAddrClass,
                            'ipTitle' => $ipAdresaTitle,
                        );
                    } else {
                        $subnetInfo = [
                            'type' => 'unknown',
                            'canViewOrEdit' => false,
                            'rowClass' => $networkBroadcastAddrClass,
                            'ipTitle' => $ipAdresaTitle,
                        ];
                    }
                    $wewimoLink = $this->getWewimoLinkFromIpAddress($ip);
                    $tr = $this->ipAdresa->addIPTableRow($ip, false, $adresyTab, $subnetInfo, null, $wewimoLink, null, false, array($this, "linker"));
                } else {
                    // nevyuzita IP, nebo adresa z Evidence dalších IP adres
                    $radek = array(
                        'ipAdresa' => $ipAdresa,
                        'rowClass' => $networkBroadcastAddrClass,
                        'ipTitle' => $ipAdresaTitle,
                    );
                    if (array_key_exists($ipAdresa, $dalsiIP)) {
                        $radek['dalsiIp'] = array(
                            'ucel' => $dalsiIP[$ipAdresa]->ucel,
                            'link' => $this->link('DalsiIp:default', array('id' => null, 'search' => $ipAdresa)),
                        );
                    }
                    $tr = $this->ipAdresa->addIPTableRow(null, false, $adresyTab, $radek);
                }

                if (array_key_exists($i, $networks)) {
                    $tr->create('td')->setRowspan($networks[$i]['ips'])->setClass('fullsubnet')->setText($networks[$i]['subnet']."\n".$networks[$i]['ips']."\n".$networks[$i]['popis']);
                    $lastindex = $i;
                    $lastlenght = $networks[$i]['ips'];
                }
            }
            //\Tracy\Debugger::barDump($ips);

            $this->template->prefix = $targetSubnet;
            $this->template->networks = $networks;
            $this->template->adresyTab = $adresyTab;
        }
    }
}
