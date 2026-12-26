<?php

declare(strict_types=1);

namespace Igniter\User\Tests\Http\Actions;

use Igniter\Admin\Classes\AdminController;
use Igniter\Admin\Http\Actions\ListController;
use Igniter\Admin\Widgets\Filter;
use Igniter\Admin\Widgets\Form;
use Igniter\Admin\Widgets\Lists;
use Igniter\Admin\Widgets\Toolbar;
use Igniter\Cart\Http\Controllers\Menus;
use Igniter\Cart\Models\Order;
use Igniter\Flame\Database\Builder;
use Igniter\User\Http\Actions\AssigneeController;
use Igniter\User\Models\User;
use Illuminate\Support\Facades\Event;
use Mockery;

it('applies scope on list query when user has restricted scope', function(): void {
    $controller = new class extends AdminController
    {
        public array $assigneeConfig = [
            'applyScopeOnListQuery' => true,
            'applyScopeOnFormQuery' => true,
        ];
    };
    $query = Mockery::mock(Builder::class);
    $user = Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('extendableGet')->with('groups')->andReturn(collect([['user_group_id' => 1], ['user_group_id' => 2]]));
    $user->shouldReceive('hasGlobalAssignableScope')->andReturn(false);
    $user->shouldReceive('hasRestrictedAssignableScope')->andReturn(true);
    $user->shouldReceive('getKey')->andReturn(1);
    $user->shouldReceive('groups->pluck->all')->andReturn([1, 2]);
    $controller->setUser($user);
    $query->shouldReceive('whereInAssignToGroup')->with([1, 2])->once();
    $query->shouldReceive('whereAssignTo')->with(1)->once();

    (new AssigneeController($controller))->assigneeApplyScope($query);
});

it('does not apply scope on list query when user has global scope', function(): void {
    $controller = resolve(Menus::class);
    $user = Mockery::mock(User::class)->makePartial();
    $query = Mockery::mock(Builder::class);
    $user->shouldReceive('hasGlobalAssignableScope')->andReturn(true);
    $controller->setUser($user);
    $query->shouldReceive('whereInAssignToGroup')->never();
    $query->shouldReceive('whereAssignTo')->never();

    $assigneeController = new AssigneeController($controller);

    $assigneeController->assigneeApplyScope($query);
});

it('does not apply scope on list query for a super user with a restricted scope', function(): void {
    $controller = resolve(Menus::class);
    $user = Mockery::mock(User::class)->makePartial();
    $query = Mockery::mock(Builder::class);
    $user->shouldReceive('isSuperUser')->andReturn(true);
    $user->shouldReceive('hasGlobalAssignableScope')->andReturn(false);
    $user->shouldReceive('hasRestrictedAssignableScope')->andReturn(true);
    $controller->setUser($user);
    $query->shouldReceive('whereInAssignToGroup')->never();
    $query->shouldReceive('whereAssignTo')->never();

    (new AssigneeController($controller))->assigneeApplyScope($query);
});

it('removes delete button from toolbar when user does not have global scope', function(): void {
    $controller = resolve(Menus::class);
    $user = Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('hasGlobalAssignableScope')->andReturn(false);
    $controller->setUser($user);
    $toolbar = new Toolbar($controller);
    $toolbar->allButtons = ['delete' => 'deleteWidget'];
    $controller->widgets = ['toolbar' => $toolbar];

    new AssigneeController($controller);

    $controller->fireEvent('controller.beforeRemap');
    $toolbar->fireEvent('toolbar.extendButtons', [$toolbar->allButtons]);

    expect($toolbar->allButtons)->not->toHaveKey('delete');
});

it('does not remove delete button from toolbar when user has global scope', function(): void {
    $controller = resolve(Menus::class);
    $user = Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('hasGlobalAssignableScope')->andReturn(true);
    $controller->setUser($user);
    $toolbar = new Toolbar($controller);
    $toolbar->allButtons = ['delete' => 'deleteWidget'];
    $controller->widgets = ['toolbar' => $toolbar];

    new AssigneeController($controller);

    $controller->fireEvent('controller.beforeRemap');
    $toolbar->fireEvent('toolbar.extendButtons', [$toolbar->allButtons]);

    expect($toolbar->allButtons)->toHaveKey('delete');
});

it('leaves an order waiting in a group unassigned when a staff member opens it', function(): void {
    $controller = resolve(Menus::class);
    $assignable = Mockery::mock(Order::class)->makePartial();
    $query = Mockery::mock(Builder::class);
    $user = Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('getKey')->andReturn(1);
    $user->shouldReceive('hasGlobalAssignableScope')->andReturn(false);
    $user->shouldReceive('hasRestrictedAssignableScope')->andReturn(true);
    $controller->setUser($user);
    $query->shouldReceive('getModel')->andReturn($user);
    $query->shouldReceive('whereInAssignToGroup')->once();
    $query->shouldReceive('whereAssignTo')->with(1)->once();
    $assignable->shouldReceive('hasAssignToGroup')->andReturn(true);
    $assignable->shouldReceive('hasAssignTo')->andReturnFalse();
    $assignable->shouldReceive('extendableGet')->with('assignee_group')->andReturnSelf();
    $assignable->shouldReceive('autoAssignEnabled')->andReturnFalse();
    $assignable->shouldReceive('cannotAssignToStaff')->with($user)->andReturnFalse();
    $assignable->shouldNotReceive('assignTo');

    $widget = new Form($controller, ['model' => $assignable]);

    new AssigneeController($controller);
    $controller->fireEvent('controller.beforeRemap');

    $controller->fireEvent('admin.controller.extendFormQuery', [$query]);
    Event::dispatch('admin.form.extendFields', [$widget]);
});

function assigneeAwareController(User $user): AdminController
{
    $controller = new class extends AdminController
    {
        public array $implement = [
            ListController::class,
            AssigneeController::class,
        ];

        public array $listConfig = [
            'list' => [
                'model' => Order::class,
                'configFile' => [
                    'list' => [
                        'columns' => [
                            'order_id' => ['label' => 'ID', 'type' => 'number'],
                        ],
                    ],
                ],
            ],
        ];
    };

    $controller->setUser($user);

    return $controller;
}

function assigneeListWidget(AdminController $controller): Lists
{
    return new Lists($controller, [
        'alias' => 'list',
        'model' => new Order,
        'columns' => ['order_id' => ['label' => 'ID', 'type' => 'number']],
    ]);
}

it('applies scope on list query when extended', function(): void {
    $controller = assigneeAwareController(User::factory()->create(['sale_permission' => 3]));
    $controller->fireEvent('controller.beforeRemap');

    $query = Order::query();
    assigneeListWidget($controller)->fireSystemEvent('admin.list.extendQuery', [$query]);

    expect($query->toSql())->toContain('assignee_id');
});

it('does not apply scope on list widgets made before the controller is remapped', function(): void {
    $controller = assigneeAwareController(User::factory()->create(['sale_permission' => 3]));

    $query = Order::query();
    assigneeListWidget($controller)->fireSystemEvent('admin.list.extendQuery', [$query]);

    expect($query->toSql())->not->toContain('assignee_id');
});

it('removes assignee scope when user has restricted scope', function(): void {
    $controller = assigneeAwareController(User::factory()->create(['sale_permission' => 3]));
    $controller->fireEvent('controller.beforeRemap');

    $widget = new Filter($controller);
    $widget->scopes = ['assignee' => 'some_scope'];

    $widget->fireSystemEvent('admin.filter.extendScopesBefore');

    expect($widget->scopes)->not->toHaveKey('assignee');
});

it('keeps the assignee scope on filters made before the controller is remapped', function(): void {
    $controller = assigneeAwareController(User::factory()->create(['sale_permission' => 3]));

    $widget = new Filter($controller);
    $widget->scopes = ['assignee' => 'some_scope'];
    $widget->fireSystemEvent('admin.filter.extendScopesBefore');

    expect($widget->scopes)->toHaveKey('assignee');
});

it('does not add global list or filter listeners on each request', function(): void {
    $listListeners = count(Event::getListeners('admin.list.extendQuery'));
    $filterListeners = count(Event::getListeners('admin.filter.extendScopesBefore'));

    foreach ([1, 2] as $ignored) {
        $controller = assigneeAwareController(User::factory()->create(['sale_permission' => 3]));
        $controller->fireEvent('controller.beforeRemap');
    }

    expect(count(Event::getListeners('admin.list.extendQuery')))->toBe($listListeners)
        ->and(count(Event::getListeners('admin.filter.extendScopesBefore')))->toBe($filterListeners);
});

it("does not apply an earlier request's assignee scope to a later request's list", function(): void {
    // First request: a staff member who only sees their own orders.
    $restricted = assigneeAwareController(User::factory()->create(['sale_permission' => 3]));
    $restricted->fireEvent('controller.beforeRemap');
    assigneeListWidget($restricted);

    // Next request on the same worker: a super user, who sees every order.
    $superUser = assigneeAwareController(User::factory()->superUser()->create());
    $superUser->fireEvent('controller.beforeRemap');

    $query = Order::query();
    assigneeListWidget($superUser)->fireSystemEvent('admin.list.extendQuery', [$query]);

    expect($query->toSql())->not->toContain('assignee');
});

it('keeps the restricted filter scope to the request that set it', function(): void {
    $restricted = assigneeAwareController(User::factory()->create(['sale_permission' => 3]));
    $restricted->fireEvent('controller.beforeRemap');

    $superUser = assigneeAwareController(User::factory()->superUser()->create());
    $superUser->fireEvent('controller.beforeRemap');

    $widget = new Filter($superUser);
    $widget->scopes = ['assignee' => 'some_scope'];
    $widget->fireSystemEvent('admin.filter.extendScopesBefore');

    expect($widget->scopes)->toHaveKey('assignee');
});
