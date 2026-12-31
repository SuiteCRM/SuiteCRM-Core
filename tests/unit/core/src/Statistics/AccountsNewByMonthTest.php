<?php

/**
 * SuiteCRM is a customer relationship management program developed by SuiteCRM Ltd.
 * Copyright (C) 2026 SuiteCRM Ltd.
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3 as published by the
 * Free Software Foundation with the addition of the following permission added
 * to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
 * IN WHICH THE COPYRIGHT IS OWNED BY SUITECRM, SUITECRM DISCLAIMS THE
 * WARRANTY OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License for more
 * details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License
 * version 3, these Appropriate Legal Notices must retain the display of the
 * "Supercharged by SuiteCRM" logo. If the display of the logos is not reasonably
 * feasible for technical reasons, the Appropriate Legal Notices must display
 * the words "Supercharged by SuiteCRM".
 */

namespace App\Tests\unit\core\src\Statistics;

use App\Data\LegacyHandler\ListDataQueryHandler;
use App\Engine\LegacyHandler\LegacyScopeState;
use App\Module\Accounts\Statistics\Series\AccountsNewByMonth;
use App\Module\Service\ModuleNameMapperInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;

class AccountsNewByMonthTest extends TestCase
{
    public function testGenerateQueryUsesInclusiveStartOfTwelveMonthWindow(): void
    {
        $handler = $this->createTestableHandler();

        $months = $handler->exposeGetMonths();
        $expectedStartDate = $months[0].'-01';
        $expectedEndDate = date('Y-m-d', strtotime(date('Y-m-d').' +1 day'));
        $dayBeforeWindow = date('Y-m-d', strtotime($expectedStartDate.' -1 day'));

        $query = $handler->exposeGenerateQuery(['where' => 'accounts.deleted = 0']);

        self::assertCount(12, $months);
        self::assertStringContainsString("accounts.date_entered >= '$expectedStartDate'", $query['where']);
        self::assertStringContainsString("accounts.date_entered < '$expectedEndDate'", $query['where']);
        self::assertStringNotContainsString($dayBeforeWindow, $query['where']);
    }

    public function testBuildMultiSeriesIgnoresRowsOutsideTwelveMonthWindow(): void
    {
        $handler = $this->createTestableHandler();

        $months = $handler->exposeGetMonths();
        $monthBeforeWindow = date('Y-m', strtotime($months[0].'-01 -1 month'));

        $rows = [
            ['yearmonth' => $monthBeforeWindow, 'value' => '3'],
            ['yearmonth' => $months[0], 'value' => '5'],
            ['yearmonth' => $months[11], 'value' => '2'],
        ];

        $result = $handler->exposeBuildMultiSeries($rows, '', 'yearmonth', 'value', $months, true);

        self::assertCount(1, $result->multiSeries);
        $items = $result->multiSeries[0]->series;
        self::assertCount(12, $items);

        $valuesByMonth = [];
        foreach ($items as $item) {
            $valuesByMonth[$item->name] = $item->value;
        }

        self::assertArrayNotHasKey($monthBeforeWindow, $valuesByMonth);
        self::assertSame('5', $valuesByMonth[$months[0]]);
        self::assertSame('2', $valuesByMonth[$months[11]]);
        self::assertSame('0', $valuesByMonth[$months[5]]);
    }

    private function createTestableHandler(): object
    {
        $legacyScopeState = $this->createMock(LegacyScopeState::class);
        $queryHandler = $this->createMock(ListDataQueryHandler::class);
        $moduleNameMapper = $this->createMock(ModuleNameMapperInterface::class);
        $requestStack = new RequestStack();

        return new class('', '', '', '', $legacyScopeState, $queryHandler, $moduleNameMapper, $requestStack) extends AccountsNewByMonth {
            public function exposeGetMonths(): array
            {
                return $this->getMonths();
            }

            public function exposeGenerateQuery(array $query): array
            {
                return $this->generateQuery($query);
            }

            public function exposeBuildMultiSeries(
                array $result,
                string $groupingField,
                string $nameField,
                string $valueField,
                array $defaultValues,
                bool $addEmpty = false,
            ) {
                return $this->buildMultiSeries($result, $groupingField, $nameField, $valueField, $defaultValues, $addEmpty);
            }
        };
    }
}
