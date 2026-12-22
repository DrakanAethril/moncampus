<?php

declare(strict_types=1);

namespace App\Form\CollaborativeDocument;

use App\Enum\OfficeFileType;
use App\Form\FilePickerType;
use App\Service\UploadPolicy;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;

/**
 * « Nouveau document » (§9): a title, a kind, and optionally a model sent or picked in the file
 * library (UploadPolicy::officeModels()), whose kind then wins over the one ticked. Not entity-backed: the
 * document is made by App\Service\CollaborativeDocument\CollaborativeDocumentCreator.
 */
class CollaborativeDocumentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'collabDocumentTitleFieldLabel',
                'required' => false,
                'constraints' => [new Length(max: 180)],
                'attr' => ['maxlength' => 180, 'autofocus' => true],
            ])
            ->add('type', EnumType::class, [
                'class' => OfficeFileType::class,
                'label' => 'collabDocumentTypeFieldLabel',
                'expanded' => true,
                'choice_label' => static fn (OfficeFileType $type): string => $type->labelKey(),
                'data' => OfficeFileType::Word,
            ])
            ->add('model', FilePickerType::class, [
                'label' => 'collabDocumentModelFieldLabel',
                'help' => 'collabDocumentModelFieldHelp',
                'required' => false,
                'policy' => UploadPolicy::officeModels(),
                'library' => true,
            ])
        ;
    }
}
