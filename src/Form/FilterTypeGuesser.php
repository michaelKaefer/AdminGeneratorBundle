<?php

namespace MichaelKaefer\AdminGeneratorBundle\Form;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ToManyAssociationMapping;
use Doctrine\Persistence\ManagerRegistry;
use MichaelKaefer\AdminGeneratorBundle\Form\Type\TableChoiceType;
use MichaelKaefer\AdminGeneratorBundle\Object\Translator;
use MichaelKaefer\Table\Attribute\AsTableType;
use Spiriit\Bundle\FormFilterBundle\Filter\FilterOperands;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\BooleanFilterType;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\DateRangeFilterType;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\DateTimeRangeFilterType;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\EntityFilterType;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\EnumFilterType;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\NumberRangeFilterType;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\TextFilterType;
use Symfony\Component\Form\FormTypeGuesserInterface;
use Symfony\Component\Form\Guess\Guess;
use Symfony\Component\Form\Guess\TypeGuess;
use Symfony\Component\Form\Guess\ValueGuess;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Guesses the filter form type of a property from its Doctrine mapping, for the fields of a filter form that are
 * marked with FilterField but declare no type.
 *
 * Associations to an entity with #[AsTableType] are chosen in a TableChoiceType, other associations in an
 * EntityFilterType.
 *
 * Not tagged as "form.type_guesser" on purpose: it is only meant for filter forms and must not take part in guessing
 * the fields of the other forms.
 */
final readonly class FilterTypeGuesser implements FormTypeGuesserInterface
{
    private const string TRANSLATION_DOMAIN = 'MichaelKaeferAdminGeneratorBundle';

    public function __construct(
        private ManagerRegistry $managerRegistry,
        private Translator $translator,
    ) {
    }

    public function guessType(string $class, string $property): ?TypeGuess
    {
        /** @var ClassMetadata $classMetadata */
        $classMetadata = $this->managerRegistry->getManagerForClass($class)?->getClassMetadata($class);
        if (null === $classMetadata) {
            return null;
        }

        // Filter forms are laid out without labels
        $label = ['label' => false];

        if ($classMetadata->hasAssociation($property)) {
            $associationMapping = $classMetadata->getAssociationMapping($property);
            $target = $associationMapping->targetEntity;
            $options = $label + [
                'class' => $target,
                'multiple' => $associationMapping instanceof ToManyAssociationMapping,
            ];

            if (new \ReflectionClass($target)->getAttributes(AsTableType::class, \ReflectionAttribute::IS_INSTANCEOF)) {
                return new TypeGuess(TableChoiceType::class, $options + [
                    'table' => $target,
                    'required' => false,
                    'display' => 'select',
                    // The block prefix is "table_choice", so the filter of EntityFilterType is applied explicitly
                    'apply_filter' => 'filter_entity',
                ], Guess::HIGH_CONFIDENCE);
            }

            return new TypeGuess(EntityFilterType::class, $options, Guess::HIGH_CONFIDENCE);
        }

        if (!$classMetadata->hasField($property)) {
            return null;
        }

        $fieldMapping = $classMetadata->getFieldMapping($property);

        if (null !== $fieldMapping->enumType) {
            return new TypeGuess(EnumFilterType::class, $label + [
                'class' => $fieldMapping->enumType,
            ], Guess::HIGH_CONFIDENCE);
        }

        return match ($fieldMapping->type) {
            Types::STRING, Types::ASCII_STRING, Types::TEXT, Types::GUID => new TypeGuess(TextFilterType::class, $label + [
                'condition_pattern' => FilterOperands::STRING_CONTAINS,
                'attr' => [
                    'placeholder' => new TranslatableMessage('filter.text.placeholder', [
                        '%property%' => $this->translator->transProperty($class, $property),
                    ], self::TRANSLATION_DOMAIN),
                ],
            ], Guess::HIGH_CONFIDENCE),
            Types::BOOLEAN => new TypeGuess(BooleanFilterType::class, $label, Guess::HIGH_CONFIDENCE),
            Types::SMALLINT, Types::INTEGER, Types::BIGINT, Types::SMALLFLOAT, Types::FLOAT, Types::DECIMAL => new TypeGuess(NumberRangeFilterType::class, $label + [
                'left_number_options' => $this->rangeOptions('from') + [
                    'condition_operator' => FilterOperands::OPERATOR_GREATER_THAN_EQUAL,
                ],
                'right_number_options' => $this->rangeOptions('to') + [
                    'condition_operator' => FilterOperands::OPERATOR_LOWER_THAN_EQUAL,
                ],
            ], Guess::HIGH_CONFIDENCE),
            Types::DATE_MUTABLE, Types::DATE_IMMUTABLE => new TypeGuess(DateRangeFilterType::class, $label + [
                'left_date_options' => $this->rangeOptions('from') + ['widget' => 'single_text'],
                'right_date_options' => $this->rangeOptions('to') + ['widget' => 'single_text'],
            ], Guess::HIGH_CONFIDENCE),
            Types::DATETIME_MUTABLE, Types::DATETIME_IMMUTABLE, Types::DATETIMETZ_MUTABLE, Types::DATETIMETZ_IMMUTABLE => new TypeGuess(DateTimeRangeFilterType::class, $label + [
                'left_datetime_options' => $this->rangeOptions('from') + ['widget' => 'single_text'],
                'right_datetime_options' => $this->rangeOptions('to') + ['widget' => 'single_text'],
            ], Guess::HIGH_CONFIDENCE),
            default => null,
        };
    }

    public function guessRequired(string $class, string $property): ?ValueGuess
    {
        return null;
    }

    public function guessMaxLength(string $class, string $property): ?ValueGuess
    {
        return null;
    }

    public function guessPattern(string $class, string $property): ?ValueGuess
    {
        return null;
    }

    /**
     * @param 'from'|'to' $bound
     *
     * @return array<string, mixed>
     */
    private function rangeOptions(string $bound): array
    {
        return [
            'label' => 'filter.range.'.$bound,
            'translation_domain' => self::TRANSLATION_DOMAIN,
        ];
    }
}
