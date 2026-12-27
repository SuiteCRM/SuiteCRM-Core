<?php

use SuiteCRM\Test\SuitePHPUnitFrameworkTestCase;

require_once __DIR__ . '/../../../../../include/portability/ApiBeanMapper/ModuleMappers/Alerts/TargetModuleLabelMapper.php';

class TargetModuleLabelMapperTest extends SuitePHPUnitFrameworkTestCase
{
    private $originalBeanList;
    private $originalAppListStrings;
    private $originalAppStrings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalBeanList = $GLOBALS['beanList'] ?? null;
        $this->originalAppListStrings = $GLOBALS['app_list_strings'] ?? null;
        $this->originalAppStrings = $GLOBALS['app_strings'] ?? null;

        $GLOBALS['beanList'] = [
            'Calls' => 'Call',
            'Meetings' => 'Meeting',
            'ManualMigrationTasks' => 'ManualMigrationTask',
            'Accounts' => 'Account',
        ];
        $GLOBALS['app_list_strings'] = [
            'moduleListSingular' => [
                'Calls' => 'Llamada',
                'Meetings' => 'Reunión',
                'ManualMigrationTasks' => 'Migración manual',
            ],
            'moduleList' => [
                'Calls' => 'Llamadas',
                'Meetings' => 'Reuniones',
                'Accounts' => 'Cuentas',
            ],
        ];
        $GLOBALS['app_strings'] = [
            'LBL_ALERT_STATUS_COMPLETED' => 'Completado',
        ];
    }

    protected function tearDown(): void
    {
        $GLOBALS['beanList'] = $this->originalBeanList;
        $GLOBALS['app_list_strings'] = $this->originalAppListStrings;
        $GLOBALS['app_strings'] = $this->originalAppStrings;

        parent::tearDown();
    }

    public function testResolvesLocalizedLabelWhenTargetModuleIsBeanName(): void
    {
        $mapper = new TargetModuleLabelMapper();

        $callAlert = BeanFactory::newBean('Alerts');
        $callAlert->target_module = 'Call';
        $callContainer = [];
        $mapper->toApi($callAlert, $callContainer);
        self::assertSame('Llamada', $callContainer['target_module_label']);

        $meetingAlert = BeanFactory::newBean('Alerts');
        $meetingAlert->target_module = 'Meeting';
        $meetingContainer = [];
        $mapper->toApi($meetingAlert, $meetingContainer);
        self::assertSame('Reunión', $meetingContainer['target_module_label']);
    }

    public function testResolvesLocalizedLabelWhenTargetModuleIsModuleNameWithStatus(): void
    {
        $mapper = new TargetModuleLabelMapper();

        $alert = BeanFactory::newBean('Alerts');
        $alert->target_module = 'ManualMigrationTasks';
        $alert->status = 'completed';
        $container = [];
        $mapper->toApi($alert, $container);

        self::assertSame('Migración manual - Completado', $container['target_module_label']);
    }

    public function testFallsBackToModuleListWhenSingularLabelMissing(): void
    {
        $mapper = new TargetModuleLabelMapper();

        $alert = BeanFactory::newBean('Alerts');
        $alert->target_module = 'Account';
        $container = [];
        $mapper->toApi($alert, $container);

        self::assertSame('Cuentas', $container['target_module_label']);
    }

    public function testReturnsRawValueForUnknownTargetModuleAndEmptyForEmpty(): void
    {
        $mapper = new TargetModuleLabelMapper();

        $unknown = BeanFactory::newBean('Alerts');
        $unknown->target_module = 'CustomLegacyLabel';
        $unknownContainer = [];
        $mapper->toApi($unknown, $unknownContainer);
        self::assertSame('CustomLegacyLabel', $unknownContainer['target_module_label']);

        $empty = BeanFactory::newBean('Alerts');
        $empty->target_module = '';
        $emptyContainer = [];
        $mapper->toApi($empty, $emptyContainer);
        self::assertSame('', $emptyContainer['target_module_label']);
    }
}
