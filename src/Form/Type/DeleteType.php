<?php

namespace MichaelKaefer\AdminGeneratorBundle\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Form\SubmitButtonTypeInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The submit button of a delete form, asking for confirmation before submitting.
 */
class DeleteType extends AbstractType implements SubmitButtonTypeInterface
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefault('confirm_message', 'Do you really want to delete this?')
            ->setAllowedTypes('confirm_message', ['string', 'null'])
            ->setInfo('confirm_message', 'The message of the confirmation dialog, translated in the domain "MichaelKaeferAdminGeneratorBundle". Null disables the confirmation.');
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        // Lets the modal of a table choice forget a deleted row (see js/form.js)
        $view->vars['attr']['data-admin-generator-delete'] = '';

        if (null !== $options['confirm_message']) {
            $view->vars['attr']['data-confirm'] = $options['confirm_message'];
        }
    }

    public function getParent(): string
    {
        return SubmitType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'delete';
    }
}
