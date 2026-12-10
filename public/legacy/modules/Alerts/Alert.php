<?php
/**
 *
 * SugarCRM Community Edition is a customer relationship management program developed by
 * SugarCRM, Inc. Copyright (C) 2004-2013 SugarCRM Inc.
 *
 * SuiteCRM is an extension to SugarCRM Community Edition developed by SalesAgility Ltd.
 * Copyright (C) 2011 - 2018 SalesAgility Ltd.
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3 as published by the
 * Free Software Foundation with the addition of the following permission added
 * to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
 * IN WHICH THE COPYRIGHT IS OWNED BY SUGARCRM, SUGARCRM DISCLAIMS THE WARRANTY
 * OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License for more
 * details.
 *
 * You should have received a copy of the GNU Affero General Public License along with
 * this program; if not, see http://www.gnu.org/licenses or write to the Free
 * Software Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA
 * 02110-1301 USA.
 *
 * You can contact SugarCRM, Inc. headquarters at 10050 North Wolfe Road,
 * SW2-130, Cupertino, CA 95014, USA. or at email address contact@sugarcrm.com.
 *
 * The interactive user interfaces in modified source and object code versions
 * of this program must display Appropriate Legal Notices, as required under
 * Section 5 of the GNU Affero General Public License version 3.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License version 3,
 * these Appropriate Legal Notices must retain the display of the "Powered by
 * SugarCRM" logo and "Supercharged by SuiteCRM" logo. If the display of the logos is not
 * reasonably feasible for technical reasons, the Appropriate Legal Notices must
 * display the words "Powered by SugarCRM" and "Supercharged by SuiteCRM".
 */

#[\AllowDynamicProperties]
class Alert extends Basic
{
    public $new_schema = true;
    public $module_dir = 'Alerts';
    public $object_name = 'Alert';
    public $table_name = 'alerts';
    public $importable = false;
    public $disable_row_level_security = true; // to ensure that modules created and deployed under CE will continue to function under team security if the instance is upgraded to PRO
    public $id;
    public $name;
    public $date_entered;
    public $date_modified;
    public $modified_user_id;
    public $modified_by_name;
    public $created_by;
    public $created_by_name;
    public $description;
    public $deleted;
    public $created_by_link;
    public $modified_user_link;
    public $assigned_user_id;
    public $assigned_user_name;
    public $assigned_user_link;
    public $is_read;
    public $snooze;

    /**
     * @var string
     */
    public $url_redirect;

    /**
     * @var string
     */
    public $type;

    /**
     * @var string
     */
    public $target_module;

    /**
     * @var string
     */
    public $reminder_id;

    /**
     * @var string
     */
    public $status;

    /**
     * @var string
     */
    public $date_start;

    public function __construct()
    {
        parent::__construct();
    }

    public function snoozeUntil()
    {

        global $current_user;

        $preference = $current_user->getPreference('snooze_alert_timer') ?? null;

        $snoozeTimer = $preference;
        if (empty($preference)) {
            require_once 'modules/Configurator/Configurator.php';
            $configurator = new Configurator();
            $snoozeTimer = $configurator->config['snooze_alert_timer'] ?? $sugar_config['snooze_alert_timer'] ?? '';
        }

        if (empty($snoozeTimer) || !is_numeric($snoozeTimer)) {
            $snoozeTimer = 600;
        }

        return date("Y-m-d H:i:s", strtotime("+ $snoozeTimer sec"));
    }

    /**
     * Disable full page views and anything that is not your own alert
     * @param $view string
     * @param $is_owner bool
     */
    public function ACLAccess($view, $is_owner = 'not_set', $in_group = 'not_set')
    {

        if (!empty($this->id) && !$this->hasAccess()) {
            return false;
        }

        if (!$is_owner) {
            return false;
        }

        switch ($view) {
            case 'list':
            case 'index':
            case 'detail':
                return false;
        }

        return parent::ACLAccess($view, $is_owner, $in_group);
    }


    public function bean_implements($interface)
    {
        switch ($interface) {
            case 'ACL':
                return true;
        }
        return false;
    }

    /**
     * @inheritDoc
     */
    public function retrieve($id = -1, $encode = true, $deleted = true)
    {
        $result = parent::retrieve($id, $encode, $deleted);

        // Nothing loaded (e.g. record not found): no row to guard, no denial.
        if (empty($this->id)) {
            return $result;
        }

        if (!$this->hasAccess()) {
            $this->logAccessDenied('retrieve');
            return null;
        }

        return $result;
    }

    public function save($check_notify = false)
    {
        if (!empty($this->id) && isFalse($this->new_with_id ?? false) && !$this->hasAccess()) {
            $this->logAccessDenied('save');
            throw new RuntimeException('Access Denied');
        }

        return parent::save($check_notify);
    }

    /**
     * @inheritDoc
     */
    public function create_new_list_query(
        $order_by,
        $where,
        $filter = array(),
        $params = array(),
        $show_deleted = 0,
        $join_type = '',
        $return_array = false,
        $parentbean = null,
        $singleSelect = false,
        $ifListForExport = false
    ) {
        global $current_user, $db;

        $ret_array = parent::create_new_list_query(
            $order_by,
            $where,
            $filter,
            $params,
            $show_deleted,
            $join_type,
            true,
            $parentbean,
            $singleSelect,
            $ifListForExport
        );

        if (is_array($ret_array)) {
            $tableName = $db->quote($this->table_name);
            $currentUserId = $db->quote($current_user->id);

            $extraWhere = "";
            if (!empty($ret_array['where'])) {
                $extraWhere = " AND ";
            }

            $extraWhere .= " $tableName.assigned_user_id = '$currentUserId' ";

            $ret_array['where'] .= $extraWhere;
        }

        if ($return_array) {
            return $ret_array;
        }

        return $ret_array['select'] . $ret_array['from'] . $ret_array['where'] . $ret_array['order_by'];
    }

    /**
     * Check if user has access to personal account
     * @return bool
     */
    public function hasAccess(): bool
    {
        global $current_user;

        return !empty($this->assigned_user_id)
            && !empty($current_user->id)
            && $this->assigned_user_id === $current_user->id;
    }

    /**
     * Log access denied
     * @param string $action
     * @return void
     */
    public function logAccessDenied(string $action): void
    {
        global $log, $current_user;

        $log->security("Alerts | Access denied. A user other than the assigned user is trying to access an alert. Action: '" . $action . "' | Current user id: '" . $current_user->id . "' | record: '" . $this->id . "'");
    }
}
