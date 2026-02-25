<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\GreaterThanOrEqual;
use Symfony\Component\Validator\Constraints\Range;

/**
 * ConfigType — Form for Custom Objects plugin settings.
 *
 * Appears as a tab in Settings > Configuration.
 * All 37 parameters from config.php are exposed here.
 */
class ConfigType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // ── General ──────────────────────────────────────────────

        $builder
            ->add('custom_objects_enabled', CheckboxType::class, [
                'label'      => 'mautic.custom.objects.config.enabled',
                'label_attr' => ['class' => 'control-label'],
                'required'   => false,
                'attr'       => [
                    'class'   => 'form-check-input',
                    'tooltip' => 'mautic.custom.objects.config.enabled.tooltip',
                ],
            ])
            ->add('custom_objects_segments_enabled', CheckboxType::class, [
                'label'      => 'mautic.custom.objects.config.segments_enabled',
                'label_attr' => ['class' => 'control-label'],
                'required'   => false,
                'attr'       => [
                    'class'   => 'form-check-input',
                    'tooltip' => 'mautic.custom.objects.config.segments_enabled.tooltip',
                ],
            ])
            ->add('custom_object_merge_filter', CheckboxType::class, [
                'label'      => 'mautic.custom.objects.config.merge_filter',
                'label_attr' => ['class' => 'control-label'],
                'required'   => false,
                'attr'       => [
                    'class'   => 'form-check-input',
                    'tooltip' => 'mautic.custom.objects.config.merge_filter.tooltip',
                ],
            ])
            ->add('custom_item_fetch_limit_per_lead', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.fetch_limit_per_lead',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.fetch_limit_per_lead.tooltip',
                ],
                'constraints' => [new GreaterThanOrEqual(['value' => 1])],
            ])
            ->add('custom_item_export_dir', TextType::class, [
                'label'      => 'mautic.custom.objects.config.export_dir',
                'label_attr' => ['class' => 'control-label'],
                'required'   => false,
                'attr'       => [
                    'class'       => 'form-control',
                    'tooltip'     => 'mautic.custom.objects.config.export_dir.tooltip',
                    'placeholder' => '%kernel.project_dir%/media/files/temp',
                ],
            ])
            ->add('custom_object_item_value_to_contact_relation_limit', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.relation_limit',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.relation_limit.tooltip',
                ],
                'constraints' => [new Range(['min' => 0, 'max' => 100])],
            ])

            // ── Cache & Performance ──────────────────────────────────

            ->add('custom_objects_cache_result_ttl', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.cache_result_ttl',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.cache_result_ttl.tooltip',
                ],
                'constraints' => [new GreaterThanOrEqual(['value' => 0])],
            ])
            ->add('custom_objects_cache_entity_ttl', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.cache_entity_ttl',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.cache_entity_ttl.tooltip',
                ],
                'constraints' => [new GreaterThanOrEqual(['value' => 0])],
            ])
            ->add('custom_objects_cache_token_ttl', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.cache_token_ttl',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.cache_token_ttl.tooltip',
                ],
                'constraints' => [new GreaterThanOrEqual(['value' => 0])],
            ])
            ->add('custom_objects_cache_segment_ttl', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.cache_segment_ttl',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.cache_segment_ttl.tooltip',
                ],
                'constraints' => [new GreaterThanOrEqual(['value' => 0])],
            ])
            ->add('custom_objects_query_max_execution_time', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.query_max_execution_time',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.query_max_execution_time.tooltip',
                ],
                'constraints' => [new Range(['min' => 1000, 'max' => 300000])],
            ])
            ->add('custom_objects_query_timeout_handler', ChoiceType::class, [
                'label'      => 'mautic.custom.objects.config.query_timeout_handler',
                'label_attr' => ['class' => 'control-label'],
                'required'   => false,
                'choices'    => [
                    'Fail Fast'  => 'fail_fast',
                    'Retry'      => 'retry',
                    'Log Only'   => 'log_only',
                ],
                'attr' => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.query_timeout_handler.tooltip',
                ],
            ])
            ->add('custom_objects_query_slow_threshold_ms', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.query_slow_threshold',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.query_slow_threshold.tooltip',
                ],
                'constraints' => [new GreaterThanOrEqual(['value' => 100])],
            ])
            ->add('custom_objects_query_performance_logging_enabled', CheckboxType::class, [
                'label'      => 'mautic.custom.objects.config.performance_logging',
                'label_attr' => ['class' => 'control-label'],
                'required'   => false,
                'attr'       => [
                    'class'   => 'form-check-input',
                    'tooltip' => 'mautic.custom.objects.config.performance_logging.tooltip',
                ],
            ])

            // ── Circuit Breaker ──────────────────────────────────────

            ->add('custom_objects_circuit_breaker_failure_threshold', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.cb_failure_threshold',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.cb_failure_threshold.tooltip',
                ],
                'constraints' => [new Range(['min' => 1, 'max' => 100])],
            ])
            ->add('custom_objects_circuit_breaker_timeout', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.cb_timeout',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.cb_timeout.tooltip',
                ],
                'constraints' => [new GreaterThanOrEqual(['value' => 1])],
            ])
            ->add('custom_objects_circuit_breaker_retry_timeout', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.cb_retry_timeout',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.cb_retry_timeout.tooltip',
                ],
                'constraints' => [new GreaterThanOrEqual(['value' => 1])],
            ])

            // ── Import Settings ──────────────────────────────────────

            ->add('custom_objects_import_batch_size', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.import_batch_size',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.import_batch_size.tooltip',
                ],
                'constraints' => [new Range(['min' => 10, 'max' => 5000])],
            ])
            ->add('custom_objects_import_memory_limit_mb', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.import_memory_limit',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.import_memory_limit.tooltip',
                ],
                'constraints' => [new Range(['min' => 64, 'max' => 4096])],
            ])
            ->add('custom_objects_import_memory_warning_threshold', NumberType::class, [
                'label'       => 'mautic.custom.objects.config.import_memory_warning',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.import_memory_warning.tooltip',
                ],
                'constraints' => [new Range(['min' => 0.1, 'max' => 1.0])],
            ])
            ->add('custom_objects_import_memory_check_interval', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.import_memory_check_interval',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.import_memory_check_interval.tooltip',
                ],
                'constraints' => [new Range(['min' => 10, 'max' => 10000])],
            ])
            ->add('custom_objects_import_progress_log_interval', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.import_progress_log_interval',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.import_progress_log_interval.tooltip',
                ],
                'constraints' => [new Range(['min' => 100, 'max' => 100000])],
            ])
            ->add('custom_objects_import_slow_batch_threshold_seconds', NumberType::class, [
                'label'       => 'mautic.custom.objects.config.import_slow_batch_threshold',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.import_slow_batch_threshold.tooltip',
                ],
                'constraints' => [new Range(['min' => 0.5, 'max' => 60.0])],
            ])
            ->add('custom_objects_import_circuit_breaker_enabled', CheckboxType::class, [
                'label'      => 'mautic.custom.objects.config.import_cb_enabled',
                'label_attr' => ['class' => 'control-label'],
                'required'   => false,
                'attr'       => [
                    'class'   => 'form-check-input',
                    'tooltip' => 'mautic.custom.objects.config.import_cb_enabled.tooltip',
                ],
            ])
            ->add('custom_objects_import_circuit_breaker_threshold', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.import_cb_threshold',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.import_cb_threshold.tooltip',
                ],
                'constraints' => [new Range(['min' => 1, 'max' => 100])],
            ])
            ->add('custom_objects_import_circuit_breaker_timeout', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.import_cb_timeout',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.import_cb_timeout.tooltip',
                ],
                'constraints' => [new GreaterThanOrEqual(['value' => 1])],
            ])
            ->add('custom_objects_import_circuit_breaker_retry', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.import_cb_retry',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.import_cb_retry.tooltip',
                ],
                'constraints' => [new GreaterThanOrEqual(['value' => 1])],
            ])
            ->add('custom_objects_import_bulk_insert_batch_size', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.import_bulk_insert_size',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.import_bulk_insert_size.tooltip',
                ],
                'constraints' => [new Range(['min' => 10, 'max' => 1000])],
            ])
            ->add('custom_objects_import_adaptive_batch_sizing_enabled', CheckboxType::class, [
                'label'      => 'mautic.custom.objects.config.import_adaptive_batch',
                'label_attr' => ['class' => 'control-label'],
                'required'   => false,
                'attr'       => [
                    'class'   => 'form-check-input',
                    'tooltip' => 'mautic.custom.objects.config.import_adaptive_batch.tooltip',
                ],
            ])

            // ── External / Connected Content ─────────────────────────

            ->add('custom_objects_external_content_max_tokens', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.ext_content_max_tokens',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.ext_content_max_tokens.tooltip',
                ],
                'constraints' => [new Range(['min' => 1, 'max' => 50])],
            ])
            ->add('custom_objects_external_content_default_cache_ttl', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.ext_content_cache_ttl',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.ext_content_cache_ttl.tooltip',
                ],
                'constraints' => [new GreaterThanOrEqual(['value' => 0])],
            ])
            ->add('custom_objects_connected_content_max_tokens', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.conn_content_max_tokens',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.conn_content_max_tokens.tooltip',
                ],
                'constraints' => [new Range(['min' => 1, 'max' => 50])],
            ])
            ->add('custom_objects_connected_content_max_timeout', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.conn_content_max_timeout',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.conn_content_max_timeout.tooltip',
                ],
                'constraints' => [new Range(['min' => 1, 'max' => 60])],
            ])
            ->add('custom_objects_connected_content_default_cache_ttl', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.conn_content_cache_ttl',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.conn_content_cache_ttl.tooltip',
                ],
                'constraints' => [new GreaterThanOrEqual(['value' => 0])],
            ])

            // ── API & Audit ──────────────────────────────────────────

            ->add('custom_objects_api_rate_limit_per_minute', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.api_rate_per_minute',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.api_rate_per_minute.tooltip',
                ],
                'constraints' => [new Range(['min' => 1, 'max' => 10000])],
            ])
            ->add('custom_objects_api_rate_limit_per_hour', IntegerType::class, [
                'label'       => 'mautic.custom.objects.config.api_rate_per_hour',
                'label_attr'  => ['class' => 'control-label'],
                'required'    => false,
                'attr'        => [
                    'class'   => 'form-control',
                    'tooltip' => 'mautic.custom.objects.config.api_rate_per_hour.tooltip',
                ],
                'constraints' => [new Range(['min' => 1, 'max' => 100000])],
            ])
            ->add('custom_objects_audit_logging_enabled', CheckboxType::class, [
                'label'      => 'mautic.custom.objects.config.audit_logging',
                'label_attr' => ['class' => 'control-label'],
                'required'   => false,
                'attr'       => [
                    'class'   => 'form-check-input',
                    'tooltip' => 'mautic.custom.objects.config.audit_logging.tooltip',
                ],
            ])

            // ── GrapesJS Block Management ────────────────────────────

            ->add('custom_objects_grapesjs_enabled_categories', TextType::class, [
                'label'      => 'mautic.custom.objects.config.grapesjs_enabled_categories',
                'label_attr' => ['class' => 'control-label'],
                'required'   => false,
                'attr'       => [
                    'class'       => 'form-control',
                    'tooltip'     => 'mautic.custom.objects.config.grapesjs_enabled_categories.tooltip',
                    'placeholder' => '["Email Modules","Custom Objects"]',
                ],
            ])
            ->add('custom_objects_grapesjs_disabled_blocks', TextType::class, [
                'label'      => 'mautic.custom.objects.config.grapesjs_disabled_blocks',
                'label_attr' => ['class' => 'control-label'],
                'required'   => false,
                'attr'       => [
                    'class'       => 'form-control',
                    'tooltip'     => 'mautic.custom.objects.config.grapesjs_disabled_blocks.tooltip',
                    'placeholder' => '[]',
                ],
            ])
            ->add('custom_objects_grapesjs_category_mapping', TextType::class, [
                'label'      => 'mautic.custom.objects.config.grapesjs_category_mapping',
                'label_attr' => ['class' => 'control-label'],
                'required'   => false,
                'attr'       => [
                    'class'       => 'form-control',
                    'tooltip'     => 'mautic.custom.objects.config.grapesjs_category_mapping.tooltip',
                    'placeholder' => '{"3": ["Email Modules"], "5": ["Email Modules","Custom Objects"]}',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
