<?php
/**
 * SuiteCRM is a customer relationship management program developed by SalesAgility Ltd.
 * Copyright (C) 2021 SalesAgility Ltd.
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3 as published by the
 * Free Software Foundation with the addition of the following permission added
 * to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
 * IN WHICH THE COPYRIGHT IS OWNED BY SALESAGILITY, SALESAGILITY DISCLAIMS THE
 * WARRANTY OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License for more
 * details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see http://www.gnu.org/licenses.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License
 * version 3, these Appropriate Legal Notices must retain the display of the
 * "Supercharged by SuiteCRM" logo. If the display of the logos is not reasonably
 * feasible for technical reasons, the Appropriate Legal Notices must display
 * the words "Supercharged by SuiteCRM".
 */


/**
 * Class AddContactsToTargetListService
 */
class AddContactsToTargetListService
{
    protected const TARGET_LIST_MODULE = 'ProspectLists';

    /**
     * Add contacts to target list
     * @param string $baseModule - module name
     * @param array $baseIds - selected record ids
     * @param string $modalModule - modal module name
     * @param string $modalId - modal selected record id
     * @return array with feedback
     */
    public function run(
        string $baseModule,
        array $baseIds,
        string $modalModule,
        string $modalId
    ): array
    {
        global $beanList;

        if (empty($baseIds) || empty($modalModule) || empty($modalId)) {
            return [
                'success' => false,
                'message' => 'LBL_RECORD_NOT_FOUND'
            ];
        }

        if (empty($baseModule) || empty($beanList[$baseModule]) || $modalModule !== self::TARGET_LIST_MODULE) {
            return [
                'success' => false,
                'message' => 'LBL_MODULE_NOT_FOUND'
            ];
        }

        $targetList = BeanFactory::getBean($modalModule, $modalId);
        if (!$targetList || !$targetList->ACLAccess('edit')) {
            return [
                'success' => false,
                'message' => 'LBL_ACCESS_DENIED'
            ];
        }

        $bean = BeanFactory::newBean($baseModule);

        if (!$bean) {
            return [
                'success' => false,
                'message' => 'LBL_RECORD_NOT_FOUND'
            ];
        }

            $result = $this->linkContactsToTargetList($bean, $baseIds, $modalModule, $modalId);

            if ($result === false) {
                return [
                    'success' => false,
                    'message' => 'LBL_ADD_CONTACTS_TO_TARGET_LIST_FAILED'
                ];
            }

            return [
                'success' => true,
                'message' => 'LBL_ADD_CONTACTS_TO_TARGET_LIST_SUCCESS'
            ];

    }

    /**
     * Link contacts to target list
     * @param SugarBean|null $bean - bean object of base module
     * @param array $baseIds
     * @param string $modalModule
     * @param string $modalId
     * @return bool
     */
    protected function linkContactsToTargetList(
        SugarBean $bean,
        array $baseIds,
        string $modalModule,
        string $modalId
    ): bool
    {
        $result = false;
        $link = $this->getLinkToModule(BeanFactory::newBean('Contacts'), $modalModule);
        if (empty($link)) {
            return false;
        }

        foreach ($baseIds as $id) {
            // A failed retrieve leaves the previous record loaded, so it must be skipped explicitly
            if (empty($bean->retrieve($id)) || !$bean->ACLAccess('view')) {
                continue;
            }

            $contacts = $bean->get_linked_beans('contacts', 'Contacts3');
            foreach ($contacts as $contact) {

                if (empty($contact)) {
                    continue;
                }

                $hasAccess = $contact->ACLAccess('edit');
                if (!$hasAccess) {
                    continue;
                }

                $relationship = $contact->load_relationship($link);

                if (!$relationship) {
                    return false;
                }
                if ($contact->{$link}->add($modalId)) {
                    $result = true;
                }
                $contact->save();
            }
        }
        return $result;
    }

    /**
     * @param SugarBean $bean
     * @param string $module
     * @return string
     */
    protected function getLinkToModule(SugarBean $bean, string $module): string
    {
        $relationshipFactory = SugarRelationshipFactory::getInstance();
        foreach ($bean->get_linked_fields() as $field => $def) {
            if (empty($def['relationship'])) {
                continue;
            }

            $relationship = $relationshipFactory->getRelationshipDef($def['relationship']);
            if (empty($relationship)) {
                continue;
            }

            if (($relationship['lhs_module'] ?? '') === $module || ($relationship['rhs_module'] ?? '') === $module) {
                return $field;
            }
        }

        return '';
    }
}
