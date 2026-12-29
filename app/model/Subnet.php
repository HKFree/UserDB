<?php

namespace App\Model;

use Nette;
use Nette\Utils\Html;

/**
 * @author
 */
class Subnet extends Table
{
    public const ERR_NOT_FOUND = 1;
    public const ERR_NO_GW = 2;
    public const ERR_MULTIPLE_GW = 3;

    public const ARP_PROXY_SUBNET = "89.248.240.0/20";
    public const ARP_PROXY_GW = "89.248.255.254";

    public const ARP_PROXY_DESCRIPTION = "Při zapnuté ARP Proxy se veřejné IP adrese z daného subnetu automaticky nastaví subnet 89.248.240/20 s bránou 89.248.255.254";

    /**
    * @var string
    */
    protected $tableName = 'Subnet';

    /** @return Nette\Database\Table\Selection<Nette\Database\Table\ActiveRow> */
    public function getSeznamSubnetu(): Nette\Database\Table\Selection {
        return $this->findAll();
    }

    /**
     * @param string $prefix
     * @return array<int, Nette\Database\Table\ActiveRow>
     */
    public function getSeznamSubnetuZacinajicich($prefix): array {
        return $this->findAll()->where("subnet LIKE ?", $prefix.'%')->fetchAll();
    }

    /** @param int|string|null $id */
    public function getSubnet($id): ?Nette\Database\Table\ActiveRow {
        return $id === null ? null : $this->find($id);
    }
    /** @param array<array-key, int|string> $subnets */
    public function deleteSubnet(array $subnets): int|true {
        if (count($subnets) > 0) {
            return $this->delete(array('id' => $subnets));
        } else {
            return true;
        }
    }

    public function getSubnetForm(Nette\Forms\Container &$subnet): void {
        $subnet->addHidden('id')->setAttribute('class', 'id subnet');
        $subnet->addText('subnet', 'Subnet', 11)->setAttribute('class', 'subnet_text subnet')->setAttribute('placeholder', 'Subnet');
        $subnet->addText('gateway', 'Gateway', 11)->setAttribute('class', 'gateway_text subnet')->setAttribute('placeholder', 'Gateway');
        $subnet->addText('popis', 'Popis')->setAttribute('class', 'popis subnet')->setAttribute('placeholder', 'Popis');
        $subnet->addCheckbox('arp_proxy', 'ARP Proxy')->setAttribute('class', 'arp_proxy_check subnet');
    }

    /**
     * Párová metoda k \App\Model\Log::getAdvancedzLogu(), Vrati seznam idSubnet -> subnet
     *
     * @param array<array-key, int|string> $ids idSubnet pro které chceme zjistit subnet
     * @return array<int, string> pole idSubnet=>subnet
     */
    public function getSubnetzDB(array $ids) {
        return $this->getTable()->where("id", $ids)->fetchPairs("id", "subnet");
    }

    /**
     * Funkce která ze seznamu subnetů vrátí jejich C verze
     *
     * Vrací pole (x.y.z, x.y.z, x.y.z)
     *
     * Př: vstup 10.107.17.0/26 , 10.107.17.64/26
     *     výstup 10.107.17
     *
     * @param iterable<Nette\Database\Table\ActiveRow> $subnets Vstupní subnety
     * @return string[] Pole s položkami
     */
    public function getAPCSubnets($subnets) {
        $results = [];
        foreach ($subnets as $subnet) {
            $out = $this->parseSubnet($subnet->subnet);
            //\Tracy\Debugger::barDump(explode(".", $out["network"]));
            list($a, $b, $c, $d) = explode(".", $out["network"]);
            $resultnet = $a .".". $b .".". $c .".";
            $results[] = $resultnet;
        }
        return array_unique($results);
    }

    /** @param iterable<Nette\Database\Table\ActiveRow> $subnets */
    public function getSubnetTable($subnets): Html {
        $tooltips = array('data-toggle' => 'tooltip', 'data-placement' => 'top');

        $subnetyTab = Html::el('table')->setClass('table table-striped');
        $tr = $subnetyTab->create('tr');
        $tr->create('th')->setText('Subnet');
        $tr->create('th')->setText('Gateway');
        $tr->create('th')->setText('ARP Proxy');
        $tr->create('th')->setText('Popis');

        foreach ($subnets as $subnet) {
            $tr = $subnetyTab->create('tr');
            $tr->create('td')->setText($subnet->subnet);
            $tr->create('td')->setText($subnet->gateway);
            $arpProxy = $tr->create('td')->create('span');
            $arpProxy->setTitle(Subnet::ARP_PROXY_DESCRIPTION)
                     ->addAttributes($tooltips);
            if (in_array($subnet->arp_proxy, [0, false], true) === false) {
                $arpProxy->setClass('label label-success');
                $arpProxy->setText("zapnuto");
            } else {
                $arpProxy->setClass('label label-default');
                $arpProxy->setText("vypnuto");
            }
            $tr->create('td')->setText($subnet->popis);
        }
        return $subnetyTab;
    }

    /**
     * Najde subnet k zadané IP adrese
     *
     * Malinko uprasené, prostě vygeneruju všechny možné subnety
     * a udělám WHERE subnet IN ...
     *
     * @param string $ip IP adresa
     * @return array{subnet: string, network: string, cidr: numeric-string, mask: string, gateway: string}|array{subnet: string, network: string, cidr: numeric-string, mask: string, error: 2}|array{error: 1}|array{error: 3, multiple_subnets: array<int, string>} Subnet a informace o něm
     */
    public function getSubnetOfIP($ip) {
        $possibleSubnets = $this->genSubnets($ip);
        $subnets = $this->findAll()->where("subnet", $possibleSubnets);

        if (count($subnets) > 1) {
            return [
                "error" => Subnet::ERR_MULTIPLE_GW,
                "multiple_subnets" => $subnets->fetchPairs("id", "subnet"),
            ];
        }

        $subnet = $subnets->fetch();
        if ($subnet !== null) {
            if (in_array($subnet->arp_proxy, [0, false], true) === false) {
                $out = $this->parseSubnet(Subnet::ARP_PROXY_SUBNET);
                $out["gateway"] = Subnet::ARP_PROXY_GW;
            } else {
                $out = $this->parseSubnet($subnet->subnet);

                if ($subnet->gateway === '' || $subnet->gateway === '0') {
                    $out["error"] = Subnet::ERR_NO_GW;
                } else {
                    $out["gateway"] = $subnet->gateway;
                }
            }

            return $out;
        }

        return ["error" => Subnet::ERR_NOT_FOUND];
    }

    /**
     * Subnety, do kterých IP adresa spadá, od nejširšího. Překrývající se subnety vrátí všechny.
     * Hledá všechny masky /0 až /32; getSubnetOfIP() zůstává u /16 až /32.
     *
     * @return list<Nette\Database\Table\ActiveRow>
     */
    public function getSubnetyObsahujiciIp(string $ip): array {
        $subnety = array_values($this->findAll()->where('subnet', $this->genSubnets($ip, 0))->fetchAll());
        usort($subnety, fn (Nette\Database\Table\ActiveRow $a, Nette\Database\Table\ActiveRow $b): int => $this->parseSubnet($a->subnet)['cidr'] <=> $this->parseSubnet($b->subnet)['cidr']);
        return $subnety;
    }

    /**
     * Funkce která ze stringu ve tvaru x.y.z.w/c rozparsuje položky
     *
     * Vrací pole
     *  - subnet (x.y.z.w/c)
     *  - network (x.y.z.w)
     *  - cidr (c)
     *  - mask (c->mask)
     *
     * @param string $subnet Vstupní subnet
     * @return array{subnet: string, network: string, cidr: numeric-string, mask: string} Pole s položkami
     */
    public function parseSubnet($subnet) {
        list($network, $cidr) = explode("/", $subnet);
        if (is_numeric($cidr) === false) {
            throw new Nette\InvalidArgumentException("Maska subnetu musí být číslo.");
        }

        return [
            "subnet" => $subnet,
            "network" => $network,
            "cidr" => $cidr,
            "mask" => $this->CIDRToMask($cidr),
        ];
    }

    /**
     * Generuje všechny možné subnety k IP adrese
     *
     * Bez druhého parametru tvoří /16 až /32, víc není snad potřeba.
     * Používá se k dotazům do DB v getSubnetOfIP() a getSubnetyObsahujiciIp()
     *
     * @param string $ip IP adresa
     * @param int $nejsirsiMaska Nejkratší maska, kterou ještě vytvoří
     * @return string[] Subnety
     */
    private function genSubnets($ip, int $nejsirsiMaska = 16) {
        $lip = ip2long($ip);
        if ($lip === false) {
            return [];
        }
        $subnets = array();
        for ($mask = 32; $mask >= $nejsirsiMaska; $mask--) {
            $lmask = pow(2, 32 - $mask);
            $subnet = long2ip((int) (floor($lip / $lmask) * $lmask));
            $subnets[] = $subnet."/".$mask;
        }
        return $subnets;
    }

    /**
     * Najde kolidující/překrývající-se subnety v DB
     *
     * @param string $s Subnet
     * @param int|string|null $apId ID testovaného subnetu - určené k vyhnutí se
     * @return false|list<string> false pokud zadaný subnet nekoliduje,
     *               pole kolidujících subnetů pokud koliduje
     */
    public function getOverlapingSubnet($s, $apId = null) {
        $posiblyColiding = $this->getPossiblyColiding($s);
        if (is_null($apId) === false) {
            $posiblyColiding = $posiblyColiding->where("Ap_id != ?", $apId);
        }

        $coliding = array();
        foreach ($posiblyColiding as $colSubnet) {
            if ($this->checkColision($colSubnet->subnet, $s)) {
                $coliding[] = $colSubnet->subnet;
            }
        }

        if (count($coliding) > 0) {
            return $coliding;
        }
        return false;
    }

    /**
     * Vrátí subnety z DB se stejnou částí před CIDR modulo 8
     *
     * příklad: při zadání 10.107.91.0/25 udělá dotaz
     * WHERE subnet LIKE 10.107.91.%/%
     *
     * Používá se, protože DB neumí se subnety přímo pracovat.
     *
     * @param string $s Subnet
     * @return Nette\Database\Table\Selection<Nette\Database\Table\ActiveRow> Možné kolidující subnety
     */
    private function getPossiblyColiding($s) {
        list($network, $cidr) = explode("/", $s);
        $bigCidr = floor((float) $cidr / 8);

        $bigNetwork = long2ip(ip2long($network) & ip2long($this->CIDRToMask($bigCidr * 8)));

        if ($bigNetwork === false) {
            throw new Nette\UnexpectedValueException("Nelze převést adresu sítě na IPv4.");
        }
        $bigNetworkExploded = explode(".", $bigNetwork);
        for ($i = 0; $i <= 3; $i++) {
            if ($i >= $bigCidr) {
                $bigNetworkExploded[$i] = "%";
            }
        }

        $bigNetworkLike = implode(".", $bigNetworkExploded)."/%";

        return $this->findAll()->where("subnet LIKE ?", $bigNetworkLike);
    }

    /**
     * Zjistí, zda dva subnety kolidují
     *
     * @param string $s1 Testovaný subnet 1
     * @param string $s2 Testovaný subnet 2
     * @return boolean false když subnety nekolidují,
     *                 true  když kolidují.
     */
    public function checkColision($s1, $s2): bool {
        list($n1, $c1) = explode("/", $s1);
        list($n2, $c2) = explode("/", $s2);

        $first_1 = ip2long($n1);
        $first_2 = ip2long($n2);
        if ($first_1 === false || $first_2 === false) {
            throw new Nette\InvalidArgumentException("Porovnání subnetů vyžaduje IPv4 adresy.");
        }
        $last_1 = $first_1 + pow(2, 32 - (float) $c1) - 1;

        $last_2 = $first_2 + pow(2, 32 - (float) $c2) - 1;

        if (($first_1 < $first_2) && ($last_1 < $first_2)) {
            return false;
        }

        if (($first_2 < $first_1) && ($last_2 < $first_1)) {
            return false;
        }

        return true;
    }

    /**
     * Funkce testující, nachází-li se IP v daném subnetu
     *
     * @param string $ip Testovaná IP
     * @param string $subnet Testovaný subnet
     * @return boolean
     */
    public function inSubnet($ip, $subnet) {
        if ($subnet === "0.0.0.0/0") {
            return true;
        }
        return $this->checkColision($ip."/32", $subnet);
    }

    /**
     * Pro zadané pole subnetů zjistí, jestli se nějaké nepřekrývají
     *
     * @param string[] $subnets Pole subnetů ke kontrole
     * @return false|list<string> false pokud se žádné dva subnety nepřekrývají
     *                          string[] pokud se překrývají
     */
    public function checkColisions($subnets) {
        $collisions = array();
        foreach ($subnets as $id1 => $subnet1) {
            foreach ($subnets as $id2 => $subnet2) {
                // Projizdime jenom trojuhelnik misto ctverce
                if ($id1 <= $id2) {
                    continue 1;
                }

                $colides = $this->checkColision($subnet1, $subnet2);
                if ($colides) {
                    $collisions[] = $subnet1." - ".$subnet2;
                }
            }
        }

        if (count($collisions) === 0) {
            return false;
        } else {
            return $collisions;
        }
    }

    /**
     * Validuje subnet (x.x.x.x/y)
     *
     * Dává pozor, jestli jde opravdu o subnet nebo IP s maskou
     * - 10.107.0.0/16 => true
     * - 10.107.0.64/16 => false
     * - 10.107.0.64/26 => true
     *
     * Maska musí být celé číslo 0 až 32 zapsané jen číslicemi (ne 024, +24, 24.0 ani 3e1),
     * aby ji každé místo, které subnet čte, přečetlo stejně.
     *
     * @param string $subnet Validovaný subnet
     * @return boolean Výsledek validace
     */
    public function validateSubnet($subnet): bool {
        $disected_subnet = explode("/", $subnet);

        // Zkontrolujeme jestli máme přesně jedno lomítko
        if (count($disected_subnet) !== 2) {
            return false;
        }

        list($network, $cidr) = $disected_subnet;

        // Zkontroluje validitu adresy sítě
        if (filter_var($network, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }

        $prefix = $this->parsePrefixLength($cidr);
        if ($prefix === null) {
            return false;
        }

        $lnet = ip2long($network);
        if ($lnet === false) {
            return false;
        }

        // Zkontrolujeme síť 0.0.0.0/0 (cokoliv jiného/0 zahodíme)
        // (hlavně protože % nemá rádo 2^32, musíme to vyfiltrovat tady)
        if ($prefix === 0) {
            return $lnet === 0;
        }

        // Zkontroluje jestli opravdu jde o subnet a ne IP/maska
        return ($lnet % (1 << (32 - $prefix))) === 0;
    }

    /**
     * Přečte masku (číslo za /) zapsanou jen číslicemi, bez úvodních nul, mezer a znamének
     *
     * @return int|null null, když zápis není celé číslo 0 až 32
     */
    private function parsePrefixLength(string $cidr): ?int {
        if (preg_match('~^(?:0|[1-9][0-9]?)\z~', $cidr) !== 1) {
            return null;
        }

        $prefix = (int) $cidr;
        return $prefix <= 32 ? $prefix : null;
    }

    /**
     * Převede CIDR (číslo za /) na masku
     *
     * například 24 na 255.255.255.0
     *
     * @param int|float|numeric-string $cidr CIDR
     * @return string Maska
     */
    public function CIDRToMask($cidr) {
        $mask = long2ip((int) (pow(2, 32) - pow(2, 32 - $cidr)));
        if ($mask === false) {
            throw new Nette\UnexpectedValueException("Nelze převést CIDR na masku IPv4.");
        }
        return $mask;
    }
}
