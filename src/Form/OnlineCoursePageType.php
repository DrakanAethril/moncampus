<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\OnlineCoursePage;
use App\Enum\OnlineCoursePageMode;
use App\Service\OnlineCourse\OnlineCourseExternalUrl;
use App\Service\OnlineCourse\OnlineCourseImageStore;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * « Ma page »: the address, what it answers with (App\Enum\OnlineCoursePageMode) - the teacher's own
 * site, or the page of the platform with the banner (its title, the title's colour, the background colour and an
 * optional picture) and the few lines of presentation of a teacher's public page
 * (design/validated/cours-en-ligne.md, §5 and §8).
 *
 * The banner and the presentation belong to the platform's page: they are checked for that choice
 * alone (the `platform` group), so that a field the screen has hidden never refuses the form.
 *
 * Not mapped onto the entity: the address does not go through a setter but through
 * App\Service\OnlineCourse\OnlineCoursePageHandles, which is what keeps the one being left
 * redirecting - and the same form serves the day the page does not exist yet. The banner picture is a
 * file the controller hands to App\Service\OnlineCourse\OnlineCourseImageStore once the page has an
 * id to file it under.
 */
class OnlineCoursePageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('handle', TextType::class, [
                'label' => 'onlineCoursePageHandleFieldLabel',
                'help' => 'onlineCoursePageHandleFieldHelp',
                'empty_data' => '',
                'constraints' => [new NotBlank(message: 'onlineCourseHandleFormatMessage')],
                'attr' => ['maxlength' => 60, 'autocomplete' => 'off', 'spellcheck' => 'false'],
            ])
            ->add('mode', ChoiceType::class, [
                'label' => 'onlineCoursePageModeFieldLabel',
                'choices' => $options['modes'],
                'choice_value' => static fn (?OnlineCoursePageMode $mode): ?string => $mode?->value,
                'choice_label' => static fn (OnlineCoursePageMode $mode): string => $mode->labelKey(),
                'expanded' => true,
                'constraints' => [new NotNull()],
            ])
            ->add('externalUrl', TextType::class, [
                'label' => 'onlineCoursePageExternalUrlFieldLabel',
                'help' => 'onlineCoursePageExternalUrlFieldHelp',
                'required' => false,
                'attr' => ['maxlength' => OnlineCourseExternalUrl::MAX_LENGTH, 'inputmode' => 'url', 'autocomplete' => 'off', 'spellcheck' => 'false', 'placeholder' => 'https://'],
            ])
            ->add('title', TextType::class, [
                'label' => 'onlineCoursePageTitleFieldLabel',
                'help' => 'onlineCoursePageTitleFieldHelp',
                'empty_data' => '',
                'constraints' => [new NotBlank(message: 'onlineCoursePageTitleRequiredMessage', groups: ['platform']), new Length(max: 150, groups: ['platform'])],
                'attr' => ['maxlength' => 150],
            ])
            ->add('titleColor', ColorType::class, [
                'label' => 'onlineCoursePageTitleColorFieldLabel',
                'constraints' => [new Regex('/^#[0-9a-fA-F]{6}$/', groups: ['platform'])],
            ])
            ->add('bannerColor', ColorType::class, [
                'label' => 'onlineCoursePageBannerColorFieldLabel',
                'constraints' => [new Regex('/^#[0-9a-fA-F]{6}$/', groups: ['platform'])],
            ])
            ->add('bannerHeight', IntegerType::class, [
                'label' => 'onlineCoursePageBannerHeightFieldLabel',
                'help' => 'onlineCoursePageBannerHeightFieldHelp',
                'help_translation_parameters' => ['%default%' => OnlineCoursePage::DEFAULT_BANNER_HEIGHT, '%min%' => OnlineCoursePage::MIN_BANNER_HEIGHT, '%max%' => OnlineCoursePage::MAX_BANNER_HEIGHT],
                'constraints' => [new NotNull(groups: ['platform']), new Range(min: OnlineCoursePage::MIN_BANNER_HEIGHT, max: OnlineCoursePage::MAX_BANNER_HEIGHT, groups: ['platform'])],
                'attr' => ['min' => OnlineCoursePage::MIN_BANNER_HEIGHT, 'max' => OnlineCoursePage::MAX_BANNER_HEIGHT, 'step' => 10],
            ])
            ->add('bannerImage', FilePickerType::class, [
                'label' => 'onlineCoursePageBannerImageFieldLabel',
                'help' => 'onlineCoursePageBannerImageFieldHelp',
                'required' => false,
                'policy' => OnlineCourseImageStore::policy(),
                // Copied into the page's own folder, like a course's picture (OnlineCourseImageStore).
                'library' => true,
            ])
            ->add('removeBannerImage', CheckboxType::class, [
                'label' => 'onlineCoursePageRemoveBannerImageFieldLabel',
                'required' => false,
            ])
            ->add('introduction', TextareaType::class, [
                'label' => 'onlineCoursePageIntroductionFieldLabel',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'modes' => [OnlineCoursePageMode::External, OnlineCoursePageMode::Platform],
            'validation_groups' => static fn (FormInterface $form): array => OnlineCoursePageMode::Platform === $form->get('mode')->getData() ? ['Default', 'platform'] : ['Default'],
        ]);
        $resolver->setAllowedTypes('modes', 'array');
    }
}
