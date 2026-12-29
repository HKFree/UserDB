<?php

declare(strict_types=1);

namespace Test;

use Tester\Assert;
use Tester\DomQuery;

require_once __DIR__ . '/bootstrap.php';

/**
 * #387: the per-address overview of a prefix shows an address kept in the registry of other IP addresses
 * as taken, with its purpose and a link to the registry.
 */
final class OtherIpSubnetPresenterTest extends DatabaseTestCase
{
    public function testPrefixDetailShowsRegistryAddressWithPurposeAndLink(): void {
        $area = $this->fixtures->area();
        $ap = $this->fixtures->ap($area->id);
        $actor = $this->fixtures->member($ap->id);
        $this->fixtures->role($actor->id, 'KONTROLA');
        $this->fixtures->subnet($ap->id, '192.0.2.0/24', '192.0.2.1');
        $this->fixtures->insert('DalsiIPAdresa', ['ip_adresa' => '192.0.2.40', 'ucel' => 'Server <dohledu> sítě', 'zmeneno' => '2026-12-01 10:30:00']);
        // The prefix is matched as text: an address of another prefix starting the same way stays out.
        $this->fixtures->insert('DalsiIPAdresa', ['ip_adresa' => '192.0.20.41', 'ucel' => 'Jiný prefix', 'zmeneno' => '2026-12-01 10:30:00']);

        $result = $this->presenters->ui($actor->id, 'Subnet', ['action' => 'detail', 'id' => '192.0.2']);

        Assert::same(200, $result->status);
        $dom = DomQuery::fromHtml($result->html);
        $registered = $dom->find('tr[id="highlightable-ip192.0.2.40"]');
        Assert::count(1, $registered);
        $links = $registered[0]->find('a');
        Assert::count(1, $links);
        Assert::same('/userdb/dalsi-ip/?search=192.0.2.40', (string) $links[0]['href']);
        Assert::same('Další IP adresa', trim((string) $links[0]));
        Assert::contains('Server &lt;dohledu&gt; sítě', (string) $registered[0]->asXML());
        Assert::notContains('Jiný prefix', $result->html);

        // The row keeps the width of a free row, so the columns of the table stay aligned.
        $free = $dom->find('tr[id="highlightable-ip192.0.2.41"]');
        Assert::count(1, $free);
        Assert::same(self::width($free[0]), self::width($registered[0]));
        Assert::notContains('Další IP adresa', (string) $free[0]->asXML());
    }

    private static function width(DomQuery $row): int {
        $width = 0;
        foreach ($row->find('td') as $cell) {
            $width += (int) ($cell['colspan'] ?? 1);
        }
        return $width;
    }
}

(new OtherIpSubnetPresenterTest())->run();
