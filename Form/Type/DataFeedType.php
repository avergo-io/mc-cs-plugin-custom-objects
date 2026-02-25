<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Form\Type;

use Mautic\CoreBundle\Form\Type\FormButtonsType;
use Mautic\CoreBundle\Form\Type\YesNoButtonGroupType;
use MauticPlugin\CustomObjectsBundle\Entity\DataFeed;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class DataFeedType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, [
            'label'      => 'custom.data_feed.name',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => ['class' => 'form-control'],
            'required'   => true,
        ]);

        $builder->add('alias', TextType::class, [
            'label'      => 'custom.data_feed.alias',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => [
                'class'   => 'form-control',
                'tooltip' => 'custom.data_feed.alias.help',
            ],
            'required' => false,
        ]);

        $builder->add('url', TextType::class, [
            'label'      => 'custom.data_feed.url',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => [
                'class'       => 'form-control',
                'placeholder' => 'https://api.example.com/data.json',
            ],
            'required' => true,
        ]);

        $builder->add('refreshInterval', ChoiceType::class, [
            'label'      => 'custom.data_feed.refresh_interval',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => ['class' => 'form-control'],
            'choices'    => [
                'custom.data_feed.interval.5min'  => 300,
                'custom.data_feed.interval.15min' => 900,
                'custom.data_feed.interval.30min' => 1800,
                'custom.data_feed.interval.1hr'   => 3600,
                'custom.data_feed.interval.6hr'   => 21600,
                'custom.data_feed.interval.12hr'  => 43200,
                'custom.data_feed.interval.24hr'  => 86400,
            ],
            'required' => true,
        ]);

        $builder->add('fieldMapping', TextareaType::class, [
            'label'      => 'custom.data_feed.field_mapping',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => [
                'class'       => 'form-control',
                'rows'        => 4,
                'placeholder' => '{"root":"data","fields":{"api_field":"display_name"}}',
                'tooltip'     => 'custom.data_feed.field_mapping.help',
            ],
            'required' => false,
        ]);

        $builder->add('isPublished', YesNoButtonGroupType::class);

        $builder->add('buttons', FormButtonsType::class);

        // Transform fieldMapping between JSON string and array
        $builder->get('fieldMapping')->addModelTransformer(
            new \Symfony\Component\Form\CallbackTransformer(
                function ($arrayValue) {
                    if (empty($arrayValue) || !is_array($arrayValue)) {
                        return '';
                    }

                    return json_encode($arrayValue, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                },
                function ($stringValue) {
                    if (empty($stringValue) || !is_string($stringValue)) {
                        return [];
                    }
                    $decoded = json_decode($stringValue, true);

                    return is_array($decoded) ? $decoded : [];
                }
            )
        );
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class'         => DataFeed::class,
            'allow_extra_fields' => true,
            'csrf_protection'    => false,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
