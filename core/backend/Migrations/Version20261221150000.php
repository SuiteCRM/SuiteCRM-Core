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

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Symfony\Component\DependencyInjection\ContainerAwareInterface;

final class Version20261221150000 extends BaseMigration implements ContainerAwareInterface
{
    private const LEGACY_AOD_SCHEDULER_JOBS = [
        'function::aodOptimiseIndex',
        'function::aodIndexUnindexed',
    ];

    private const LEGACY_AOD_HOOK_FILE = 'modules/AOD_Index/AOD_LogicHooks.php';

    public function getDescription(): string
    {
        return 'Deactivate removed legacy AOD/Lucene schedulers and remove orphaned AOD logic hooks';
    }

    public function up(Schema $schema): void
    {
        $this->deactivateLegacyAodSchedulers();
        $this->removeOrphanedAodLogicHooks();
    }

    protected function deactivateLegacyAodSchedulers(): void
    {
        try {
            $placeholders = implode(', ', array_fill(0, count(self::LEGACY_AOD_SCHEDULER_JOBS), '?'));
            $params = array_merge([date('Y-m-d H:i:s')], self::LEGACY_AOD_SCHEDULER_JOBS);

            $updated = $this->connection->executeStatement(
                "UPDATE schedulers SET status = 'Inactive', date_modified = ? WHERE deleted = 0 AND status = 'Active' AND job IN ($placeholders)",
                $params
            );

            if ($updated > 0) {
                $this->log("Migration Version20261221150000: Deactivated {$updated} legacy AOD/Lucene scheduler(s).");
            } else {
                $this->log('Migration Version20261221150000: No active legacy AOD/Lucene schedulers found, skipping.');
            }
        } catch (\Throwable $e) {
            $this->log('Migration Version20261221150000: Failed to deactivate legacy AOD/Lucene schedulers. Error: ' . $e->getMessage());
        }
    }

    protected function removeOrphanedAodLogicHooks(): void
    {
        if ($this->container === null) {
            return;
        }

        $hooksFile = $this->getProjectDir() . '/public/legacy/custom/modules/logic_hooks.php';

        if (!file_exists($hooksFile)) {
            return;
        }

        $content = file_get_contents($hooksFile);
        if ($content === false || strpos($content, self::LEGACY_AOD_HOOK_FILE) === false) {
            return;
        }

        if (!is_writable($hooksFile)) {
            $this->log('Migration Version20261221150000: custom/modules/logic_hooks.php is not writable, skipping AOD hook cleanup.');

            return;
        }

        $hook_version = 1;
        $hook_array = [];
        include $hooksFile;

        if (!is_array($hook_array)) {
            return;
        }

        $removed = 0;
        foreach ($hook_array as $event => $hooks) {
            if (!is_array($hooks)) {
                continue;
            }

            $filtered = [];
            foreach ($hooks as $entry) {
                if (is_array($entry) && ($entry[2] ?? '') === self::LEGACY_AOD_HOOK_FILE) {
                    ++$removed;
                    continue;
                }
                $filtered[] = $entry;
            }

            if (empty($filtered)) {
                unset($hook_array[$event]);
            } else {
                $hook_array[$event] = $filtered;
            }
        }

        if ($removed === 0) {
            return;
        }

        file_put_contents($hooksFile, $this->renderHooksFile($hook_array));
        $this->log("Migration Version20261221150000: Removed {$removed} orphaned AOD_LogicHooks entry(ies) from custom/modules/logic_hooks.php.");
    }

    protected function renderHooksFile(array $hookArray): string
    {
        $lines = [
            '<?php',
            '$hook_version = 1;',
            '$hook_array = [];',
        ];

        foreach ($hookArray as $event => $hooks) {
            $exportedEvent = var_export((string) $event, true);
            $lines[] = "\$hook_array[{$exportedEvent}] = [];";
            foreach ($hooks as $hook) {
                $lines[] = "\$hook_array[{$exportedEvent}][] = [{$this->formatHookEntry($hook)}];";
            }
        }

        return implode("\n", $lines) . "\n";
    }

    protected function formatHookEntry(array $hook): string
    {
        $parts = [];
        foreach ($hook as $value) {
            $parts[] = var_export($value, true);
        }

        return implode(', ', $parts);
    }

    public function down(Schema $schema): void
    {
    }
}
