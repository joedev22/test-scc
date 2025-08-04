<?php

declare(strict_types=1);

namespace App\Form\Type;

use FOS\CKEditorBundle\Form\Type\CKEditorType;
use Sylius\Bundle\ResourceBundle\Form\Type\AbstractResourceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

final class TaxonTranslationType extends AbstractResourceType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'sylius.form.taxon.name',
            ])
            ->add('slug', TextType::class, [
                'label' => 'sylius.form.taxon.slug',
            ])
            ->add('description', CKEditorType::class, [
                'required' => false,
                'label' => 'sylius.form.taxon.description',
            ])
        ;
    }

    public function getBlockPrefix(): string
    {
        return 'sylius_taxon_translation';
    }
}
