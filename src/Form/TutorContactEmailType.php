<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A tutor's contact address, corrected by the UFA from the employer's fiche
 * (App\Controller\Ufa\EnterpriseTutorController). Required - a tutor is reached and signs in by it -
 * and refused when another account already holds it, confirmed or pending, on the field rather
 * than as a unique-constraint violation at flush time.
 */
class TutorContactEmailType extends AbstractType
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var User $tutor */
        $tutor = $options['tutor'];

        $builder->add('contactEmail', EmailType::class, [
            'label' => 'ufaTutorContactEmailFieldLabel',
            'help' => 'ufaTutorContactEmailFieldHelp',
            'constraints' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 180)],
        ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($tutor): void {
            $field = $event->getForm()->get('contactEmail');
            $email = $field->getData();
            if (\is_string($email) && '' !== $email && $this->users->isContactEmailHeldByAnother($email, $tutor)) {
                $field->addError(new FormError($this->translator->trans('contactEmailAlreadyUsedMessage')));
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('tutor');
        $resolver->setAllowedTypes('tutor', User::class);
    }
}
