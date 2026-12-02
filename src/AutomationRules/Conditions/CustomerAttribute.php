<?php

declare(strict_types=1);

namespace Igniter\User\AutomationRules\Conditions;

use Igniter\Automation\AutomationException;
use Igniter\Automation\Classes\BaseModelAttributesCondition;
use Igniter\User\Models\Customer;
use Override;

class CustomerAttribute extends BaseModelAttributesCondition
{
    protected $modelClass = Customer::class;

    protected $modelAttributes;

    #[Override]
    public function conditionDetails(): array
    {
        return [
            'name' => 'Customer attribute',
            'description' => 'Customer attributes',
        ];
    }

    /**
     * Event groups this condition works with, used to filter the automation editor.
     * @return array<int, string>
     */
    public function eventGroups(): array
    {
        return ['customer'];
    }

    #[Override]
    public function defineModelAttributes(): array
    {
        return [
            'first_name' => [
                'label' => 'First Name',
                'operators' => ['is', 'is_not', 'contains', 'does_not_contain', 'is_empty', 'is_not_empty'],
            ],
            'last_name' => [
                'label' => 'Last Name',
                'operators' => ['is', 'is_not', 'contains', 'does_not_contain', 'is_empty', 'is_not_empty'],
            ],
            'telephone' => [
                'label' => 'Telephone',
                'operators' => ['is', 'is_not', 'contains', 'does_not_contain', 'is_empty', 'is_not_empty'],
            ],
            'email' => [
                'label' => 'Email address',
                'operators' => ['is', 'is_not', 'contains', 'does_not_contain', 'is_empty', 'is_not_empty'],
            ],
        ];
    }

    /**
     * Checks whether the condition is TRUE for specified parameters
     * @param array $params Specifies a list of parameters as an associative array.
     * @return bool
     */
    #[Override]
    public function isTrue(&$params)
    {
        if (!$customer = array_get($params, 'customer')) {
            throw new AutomationException('Error evaluating the customer attribute condition: the customer object is not found in the condition parameters.');
        }

        return $this->evalIsTrue($customer);
    }
}
