<?php

declare(strict_types=1);

namespace Igniter\User\Http\Actions;

use Exception;
use Igniter\Admin\Classes\AdminController;
use Igniter\Admin\Http\Actions\FormController;
use Igniter\Admin\Http\Actions\ListController;
use Igniter\Admin\Widgets\Filter;
use Igniter\Admin\Widgets\Lists;
use Igniter\Admin\Widgets\Toolbar;
use Igniter\System\Classes\ControllerAction;
use WeakMap;

class AssigneeController extends ControllerAction
{
    /**
     * Define controller assignee configuration array.
     *  $assigneeConfig = [
     *      'applyScopeOnListQuery'  => true,
     *      'applyScopeOnFormQuery'  => true,
     *  ];
     */
    public array $assigneeConfig = [];

    public array $requiredProperties = [];

    protected array $requiredConfig = [];

    /** Whether this controller's list and filter widgets get the assignee scope. */
    protected bool $assigneeScopesListWidgets = false;

    /** @var WeakMap<Lists|Filter, true> The list and filter widgets already given the assignee scope. */
    protected WeakMap $assigneeBoundWidgets;

    /**
     * Assignee Controller constructor.
     *
     * @param AdminController $controller
     *
     * @throws Exception
     */
    public function __construct($controller)
    {
        parent::__construct($controller);

        if (property_exists($controller, 'assigneeConfig')) {
            $this->assigneeConfig = $controller->assigneeConfig ?? [];
        }

        // Build configuration
        $this->setConfig($this->assigneeConfig, $this->requiredConfig);

        $this->assigneeBoundWidgets = new WeakMap;

        $this->hideAction([
            'assigneeApplyScope',
            'assigneeBindListWidget',
            'assigneeBindFilterWidget',
        ]);

        $this->controller->bindEvent('controller.beforeRemap', function(): void {
            if ($this->controller->getUser()) {
                $this->assigneeBindToolbarEvents();
                $this->assigneeBindListsEvents();
                $this->assigneeBindFormEvents();
            }
        });
    }

    public function assigneeApplyScope($query): void
    {
        $user = $this->controller->getUser();

        if ($this->assigneeSeesAll($user)) {
            return;
        }

        $query->whereInAssignToGroup($user->groups->pluck('user_group_id')->all());

        if ($user->hasRestrictedAssignableScope()) {
            $query->whereAssignTo($user->getKey());
        }
    }

    /**
     * Super users are held back by no assignee scope, whatever their sale permission says.
     */
    protected function assigneeSeesAll($user): bool
    {
        return $user->isSuperUser() || $user->hasGlobalAssignableScope();
    }

    protected function assigneeBindToolbarEvents()
    {
        if ($this->assigneeSeesAll($this->controller->getUser())) {
            return;
        }

        if (isset($this->controller->widgets['toolbar'])) {
            $toolbarWidget = $this->controller->widgets['toolbar'];
            if ($toolbarWidget instanceof Toolbar) {
                $toolbarWidget->bindEvent('toolbar.extendButtons', function() use ($toolbarWidget): void {
                    $toolbarWidget->removeButton('delete');
                });
            }
        }
    }

    protected function assigneeBindListsEvents()
    {
        // The widgets are made later, by the page action; see assigneeBindListWidget().
        $this->assigneeScopesListWidgets = $this->controller->isClassExtendedWith(ListController::class);
    }

    /**
     * Scope a list widget made by this controller to the staff member's assignees. The listener is
     * bound to the widget, not the global dispatcher, so it goes away with the widget at the end of
     * the request instead of applying to every later request in a long-running worker.
     */
    public function assigneeBindListWidget(Lists $widget): void
    {
        if (!$this->assigneeScopesListWidgets || isset($this->assigneeBoundWidgets[$widget])) {
            return;
        }

        $this->assigneeBoundWidgets[$widget] = true;

        $widget->bindEvent('list.extendQuery', function($query): void {
            if ($this->getConfig('applyScopeOnListQuery', true)) {
                $this->assigneeApplyScope($query);
            }
        }, -1);
    }

    /**
     * Hide the assignee filter from a staff member who only sees their own assignments.
     */
    public function assigneeBindFilterWidget(Filter $widget): void
    {
        if (!$this->assigneeScopesListWidgets || isset($this->assigneeBoundWidgets[$widget])) {
            return;
        }

        $this->assigneeBoundWidgets[$widget] = true;

        $widget->bindEvent('filter.extendScopesBefore', function() use ($widget): void {
            $user = $this->controller->getUser();
            if (!$this->assigneeSeesAll($user) && $user->hasRestrictedAssignableScope()) {
                unset($widget->scopes['assignee']);
            }
        }, -1);
    }

    protected function assigneeBindFormEvents()
    {
        if ($this->controller->isClassExtendedWith(FormController::class)) {
            $this->controller->bindEvent('admin.controller.extendFormQuery', function($query): void {
                if ($this->getConfig('applyScopeOnFormQuery', true)) {
                    $this->assigneeApplyScope($query);
                }
            });
        }
    }
}
