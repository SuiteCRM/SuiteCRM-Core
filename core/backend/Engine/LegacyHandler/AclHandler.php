<?php
/**
 * SuiteCRM is a customer relationship management program developed by SuiteCRM Ltd.
 * Copyright (C) 2021 SuiteCRM Ltd.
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

namespace App\Engine\LegacyHandler;

use ACLController;
use App\Engine\Service\AclManagerInterface;
use App\Module\Service\ModuleNameMapperInterface;
use BeanFactory;
use SugarBean;
use Symfony\Component\HttpFoundation\RequestStack;

class AclHandler extends LegacyHandler implements AclManagerInterface
{
    public const HANDLER_KEY = 'acl-handler';

    /**
     * Non-ACL modules whose records belong to a user: any action on the user's own records.
     * New records are assigned to the current user by the save handler.
     */
    public const OWN_RECORD_MODULES = ['SavedSearch'];

    /**
     * Non-ACL modules any user may list and view, but not change.
     */
    public const READ_ONLY_MODULES = ['Employees', 'CampaignLog'];

    /**
     * Non-ACL modules that follow the ACL of another module.
     */
    public const ACL_PARENT_MODULES = ['DocumentRevisions' => 'Documents'];

    protected const LIST_ACTIONS = ['list', 'index', 'listview'];
    protected const VIEW_ACTIONS = ['view', 'detail', 'detailview'];

    /**
     * @var ModuleNameMapperInterface
     */
    private $moduleNameMapper;

    /**
     * AclHandler constructor.
     * @param string $projectDir
     * @param string $legacyDir
     * @param string $legacySessionName
     * @param string $defaultSessionName
     * @param LegacyScopeState $legacyScopeState
     * @param ModuleNameMapperInterface $moduleNameMapper
     * @param RequestStack $session
     */
    public function __construct(
        string $projectDir,
        string $legacyDir,
        string $legacySessionName,
        string $defaultSessionName,
        LegacyScopeState $legacyScopeState,
        ModuleNameMapperInterface $moduleNameMapper,
        RequestStack $session
    )
    {
        parent::__construct(
            $projectDir,
            $legacyDir,
            $legacySessionName,
            $defaultSessionName,
            $legacyScopeState,
            $session
        );
        $this->moduleNameMapper = $moduleNameMapper;
    }

    /**
     * @inheritDoc
     */
    public function getHandlerKey(): string
    {
        return self::HANDLER_KEY;
    }

    /**
     * @inheritDoc
     */
    public function checkAccess(
        string $module,
        string $action,
        bool $isOwner = false,
        $type = 'module',
        $in_group = false
    ): bool {
        $this->init();

        $this->startLegacyApp();

        $legacyName = $this->moduleNameMapper->toLegacy($module);

        $hasAccess = ACLController::checkAccess($legacyName, $action, $isOwner, $type, $in_group);

        if (check_default_module_access($legacyName) === false) {
            $hasAccess = false;
        }

        $this->close();

        return $hasAccess;
    }

    /**
     * @inheritDoc
     */
    public function getRecordAcls(SugarBean $bean): array
    {
        $acls = [];

        $actions = ['list', 'edit', 'view', 'delete', 'export', 'import'];

        foreach ($actions as $action) {
            $hasAccess = $bean->ACLAccess($action) ?? false;

            if ($hasAccess === true) {
                $acls[] = $action;
            }
        }

        return $acls;
    }

    /**
     * @inheritDoc
     */
    public function hasBeanAccess(SugarBean $bean, string $action): bool
    {
        global $current_user;

        if (!$bean->bean_implements('ACL')) {
            return is_admin($current_user) || $this->hasUserModuleAccess($bean, strtolower($action));
        }

        return $bean->ACLAccess($action);
    }

    /**
     * Access of a regular user to the non-ACL modules used in the user views.
     * Every other non-ACL module stays admin-only.
     *
     * @param SugarBean $bean
     * @param string $action lower case
     * @return bool
     */
    protected function hasUserModuleAccess(SugarBean $bean, string $action): bool
    {
        global $current_user;

        $module = $bean->module_dir ?? '';

        if (in_array($module, self::OWN_RECORD_MODULES, true)) {
            // Listing has no record to check (the list handler passes an empty bean).
            if (in_array($action, self::LIST_ACTIONS, true)) {
                return true;
            }

            $owner = $bean->assigned_user_id ?? '';

            return $owner !== '' && $owner === ($current_user->id ?? null);
        }

        if (in_array($module, self::READ_ONLY_MODULES, true)) {
            return in_array($action, array_merge(self::LIST_ACTIONS, self::VIEW_ACTIONS), true);
        }

        if (isset(self::ACL_PARENT_MODULES[$module])) {
            $parent = BeanFactory::newBean(self::ACL_PARENT_MODULES[$module]);

            return $parent instanceof SugarBean && $parent->ACLAccess($action);
        }

        return false;
    }

    /**
     * @inheritDoc
     */
    public function checkRecordAccess(string $module, string $action, string $record): bool
    {
        $this->init();
        $this->startLegacyApp();

        $legacyName = $this->moduleNameMapper->toLegacy($module);

        $bean = BeanFactory::getBean($legacyName, $record);

        if (!$bean) {
            $this->close();

            return false;
        }

        $hasAccess = $bean->ACLAccess($action);

        $this->close();

        return $hasAccess;
    }
}
