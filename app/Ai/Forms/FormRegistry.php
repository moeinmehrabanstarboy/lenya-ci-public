<?php

namespace App\Ai\Forms;

use App\Ai\Actions\ToolRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class FormRegistry
{
    /** @var array<string, array<string, mixed>> */
    private const FORMS = [
        'projects.project.create' => [
            'title_key' => 'forms.projects.project.create.title',
            'description_key' => 'forms.projects.project.create.description',
            'tool_key' => 'projects.project.create',
            'fields' => [
                'title' => [
                    'label_key' => 'forms.projects.project.create.fields.title.label',
                    'type' => 'text',
                    'required' => true,
                ],
                'branch_id' => [
                    'label_key' => 'forms.projects.project.create.fields.branch_id.label',
                    'type' => 'number',
                    'required' => false,
                ],
                'client_party_id' => [
                    'label_key' => 'forms.projects.project.create.fields.client_party_id.label',
                    'type' => 'number',
                    'required' => false,
                ],
                'contractor_party_id' => [
                    'label_key' => 'forms.projects.project.create.fields.contractor_party_id.label',
                    'type' => 'number',
                    'required' => false,
                ],
                'location' => [
                    'label_key' => 'forms.projects.project.create.fields.location.label',
                    'type' => 'text',
                    'required' => false,
                ],
                'starts_on' => [
                    'label_key' => 'forms.projects.project.create.fields.starts_on.label',
                    'type' => 'date',
                    'required' => false,
                ],
                'ends_on' => [
                    'label_key' => 'forms.projects.project.create.fields.ends_on.label',
                    'type' => 'date',
                    'required' => false,
                ],
            ],
        ],
        'workspace.branch.create' => [
            'title_key' => 'forms.workspace.branch.create.title',
            'description_key' => 'forms.workspace.branch.create.description',
            'tool_key' => 'workspace.branch.create',
            'fields' => [
                'name' => [
                    'label_key' => 'forms.workspace.branch.create.fields.name.label',
                    'placeholder_key' => 'forms.workspace.branch.create.fields.name.placeholder',
                    'type' => 'text',
                    'required' => true,
                ],
                'phone' => [
                    'label_key' => 'forms.workspace.branch.create.fields.phone.label',
                    'type' => 'tel',
                    'required' => false,
                ],
                'email' => [
                    'label_key' => 'forms.workspace.branch.create.fields.email.label',
                    'type' => 'email',
                    'required' => false,
                ],
                'country_code' => [
                    'label_key' => 'forms.workspace.branch.create.fields.country_code.label',
                    'type' => 'text',
                    'required' => false,
                    'default' => 'IR',
                ],
                'province' => [
                    'label_key' => 'forms.workspace.branch.create.fields.province.label',
                    'type' => 'text',
                    'required' => false,
                ],
                'city' => [
                    'label_key' => 'forms.workspace.branch.create.fields.city.label',
                    'type' => 'text',
                    'required' => false,
                ],
                'address' => [
                    'label_key' => 'forms.workspace.branch.create.fields.address.label',
                    'type' => 'textarea',
                    'required' => false,
                ],
                'postal_code' => [
                    'label_key' => 'forms.workspace.branch.create.fields.postal_code.label',
                    'type' => 'text',
                    'required' => false,
                ],
                'is_main' => [
                    'label_key' => 'forms.workspace.branch.create.fields.is_main.label',
                    'type' => 'boolean',
                    'required' => false,
                ],
                'status' => [
                    'label_key' => 'forms.workspace.branch.create.fields.status.label',
                    'type' => 'select',
                    'required' => false,
                    'options' => [
                        [
                            'value' => 'active',
                            'label_key' => 'forms.workspace.branch.create.fields.status.options.active',
                        ],
                        [
                            'value' => 'inactive',
                            'label_key' => 'forms.workspace.branch.create.fields.status.options.inactive',
                        ],
                    ],
                ],
            ],
        ],
        'workspace.branch.update' => [
            'title_key' => 'forms.workspace.branch.update.title',
            'description_key' => 'forms.workspace.branch.update.description',
            'tool_key' => 'workspace.branch.update',
            'fields' => [
                'branch_name' => [
                    'label_key' => 'forms.workspace.branch.update.fields.branch_name.label',
                    'placeholder_key' => 'forms.workspace.branch.update.fields.branch_name.placeholder',
                    'type' => 'text',
                    'required' => true,
                ],
                'branch_city' => [
                    'label_key' => 'forms.workspace.branch.update.fields.branch_city.label',
                    'type' => 'text',
                    'required' => false,
                ],
                'branch_province' => [
                    'label_key' => 'forms.workspace.branch.update.fields.branch_province.label',
                    'type' => 'text',
                    'required' => false,
                ],
                'name' => [
                    'label_key' => 'forms.workspace.branch.update.fields.name.label',
                    'type' => 'text',
                    'required' => false,
                ],
                'province' => [
                    'label_key' => 'forms.workspace.branch.update.fields.province.label',
                    'type' => 'text',
                    'required' => false,
                ],
                'city' => [
                    'label_key' => 'forms.workspace.branch.update.fields.city.label',
                    'type' => 'text',
                    'required' => false,
                ],
            ],
        ],
    ];

    public function __construct(
        private readonly ToolRegistry $tools,
    ) {}

    /** @return list<array<string, mixed>> */
    public function availableTo(array $trustedContext): array
    {
        $forms = [];

        foreach (array_keys(self::FORMS) as $formKey) {
            try {
                $definition = $this->definition($formKey);
                $this->tools->assertCanUse($definition['tool_key'], $trustedContext);
                $forms[] = $definition;
            } catch (AuthorizationException|ModelNotFoundException) {
                // Inaccessible tools do not reveal their corresponding forms.
            }
        }

        return $forms;
    }

    /** @return array<string, mixed> */
    public function definition(string $formKey): array
    {
        $form = self::FORMS[$formKey] ?? null;

        if ($form === null) {
            throw (new ModelNotFoundException)->setModel('AI form', [$formKey]);
        }

        $tool = $this->tools->definition($form['tool_key']);

        return [
            'key' => $formKey,
            'version' => '1.0.0',
            'title' => __($form['title_key']),
            'description' => __($form['description_key']),
            'tool_key' => $form['tool_key'],
            'fields' => $this->localizedFields($form['fields']),
            'input_schema' => $tool['input_schema'],
        ];
    }

    /**
     * Resolve only presentation metadata. Field keys, input types, defaults,
     * required flags and option values remain stable for validation and tools.
     *
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, array<string, mixed>>
     */
    private function localizedFields(array $fields): array
    {
        foreach ($fields as $key => $field) {
            if (isset($field['label_key']) && is_string($field['label_key'])) {
                $field['label'] = __($field['label_key']);
                unset($field['label_key']);
            }

            if (isset($field['placeholder_key']) && is_string($field['placeholder_key'])) {
                $field['placeholder'] = __($field['placeholder_key']);
                unset($field['placeholder_key']);
            }

            if (is_array($field['options'] ?? null)) {
                $field['options'] = array_map(
                    static function (array $option): array {
                        if (isset($option['label_key']) && is_string($option['label_key'])) {
                            $option['label'] = __($option['label_key']);
                            unset($option['label_key']);
                        }

                        return $option;
                    },
                    $field['options'],
                );
            }

            $fields[$key] = $field;
        }

        return $fields;
    }
}
