<?php

namespace MichaelKaefer\AdminGeneratorBundle\Tests\Form;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\Persistence\ManagerRegistry;
use MichaelKaefer\AdminGeneratorBundle\Form\FilterTypeGuesser;
use MichaelKaefer\AdminGeneratorBundle\Form\Type\TableChoiceType;
use MichaelKaefer\AdminGeneratorBundle\Object\Translator;
use MichaelKaefer\AdminGeneratorBundle\Tests\Fixture\Entity\Developer;
use MichaelKaefer\AdminGeneratorBundle\Tests\Fixture\Entity\Skill;
use MichaelKaefer\AdminGeneratorBundle\Tests\Fixture\Entity\Team;
use MichaelKaefer\AdminGeneratorBundle\Tests\Fixture\Enum\Level;
use MichaelKaefer\Table\TableFactoryInterface;
use MichaelKaefer\Table\TableViewFactoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Spiriit\Bundle\FormFilterBundle\Filter\FilterOperands;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\FilterTypeExtension;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\BooleanFilterType;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\DateRangeFilterType;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\DateTimeRangeFilterType;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\EntityFilterType;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\EnumFilterType;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\NumberRangeFilterType;
use Spiriit\Bundle\FormFilterBundle\Filter\Form\Type\TextFilterType;
use Symfony\Bridge\Doctrine\Form\DoctrineOrmExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

final class FilterTypeGuesserTest extends TestCase
{
    private FilterTypeGuesser $guesser;
    private FormFactoryInterface $formFactory;

    protected function setUp(): void
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__).'/Fixture/Entity'], true);
        $config->enableNativeLazyObjects(true);
        $em = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);

        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em);

        $this->guesser = new FilterTypeGuesser($registry, new Translator($this->createStub(TranslatorInterface::class)));

        $this->formFactory = Forms::createFormFactoryBuilder()
            ->addExtension(new DoctrineOrmExtension($registry))
            ->addTypeExtension(new FilterTypeExtension())
            ->addType(new TableChoiceType($this->createStub(TableFactoryInterface::class), $this->createStub(TableViewFactoryInterface::class)))
            ->getFormFactory();
    }

    /**
     * @return iterable<string, array{string, class-string}>
     */
    public static function provideTypes(): iterable
    {
        yield 'string' => ['name', TextFilterType::class];
        yield 'boolean' => ['active', BooleanFilterType::class];
        yield 'number' => ['id', NumberRangeFilterType::class];
        yield 'decimal' => ['budget', NumberRangeFilterType::class];
        yield 'date' => ['foundedOn', DateRangeFilterType::class];
        yield 'datetime' => ['updatedAt', DateTimeRangeFilterType::class];
        yield 'enum' => ['level', EnumFilterType::class];
        yield 'to one' => ['lead', EntityFilterType::class];
        yield 'to many' => ['members', EntityFilterType::class];
        yield 'to many with table' => ['skills', TableChoiceType::class];
    }

    #[DataProvider('provideTypes')]
    public function testGuessesTypeWithoutLabel(string $property, string $type): void
    {
        $guess = $this->guesser->guessType(Team::class, $property);

        self::assertNotNull($guess);
        self::assertSame($type, $guess->getType());
        self::assertFalse($guess->getOptions()['label']);
    }

    public function testGuessedOptionsAreAcceptedByTheFilterTypes(): void
    {
        $builder = $this->formFactory->createBuilder();
        foreach (array_column(iterator_to_array(self::provideTypes()), 0) as $property) {
            $guess = $this->guesser->guessType(Team::class, $property);
            $builder->add($property, $guess->getType(), $guess->getOptions());
        }

        self::assertCount(10, $builder->getForm());
    }

    public function testTextSearchesSubstrings(): void
    {
        self::assertSame(FilterOperands::STRING_CONTAINS, $this->guesser->guessType(Team::class, 'name')->getOptions()['condition_pattern']);
    }

    public function testTextHasAPlaceholderNamingTheProperty(): void
    {
        $placeholder = $this->guesser->guessType(Team::class, 'name')->getOptions()['attr']['placeholder'];

        self::assertEquals(new TranslatableMessage('filter.text.placeholder', [
            '%property%' => new TranslatableMessage('objects.'.Team::class.'.properties.name', [], 'MichaelKaeferAdminGeneratorBundle'),
        ], 'MichaelKaeferAdminGeneratorBundle'), $placeholder);
    }

    public function testNumberRangeIsInclusive(): void
    {
        $options = $this->guesser->guessType(Team::class, 'budget')->getOptions();

        self::assertSame(FilterOperands::OPERATOR_GREATER_THAN_EQUAL, $options['left_number_options']['condition_operator']);
        self::assertSame(FilterOperands::OPERATOR_LOWER_THAN_EQUAL, $options['right_number_options']['condition_operator']);
        self::assertSame('filter.range.from', $options['left_number_options']['label']);
        self::assertSame('filter.range.to', $options['right_number_options']['label']);
    }

    public function testDateRangeUsesSingleTextWidgets(): void
    {
        $options = $this->guesser->guessType(Team::class, 'foundedOn')->getOptions();

        self::assertSame('single_text', $options['left_date_options']['widget']);
        self::assertSame('single_text', $options['right_date_options']['widget']);
    }

    public function testEnumGetsItsClass(): void
    {
        self::assertSame(Level::class, $this->guesser->guessType(Team::class, 'level')->getOptions()['class']);
    }

    public function testAssociationsGetTargetAndMultiple(): void
    {
        $lead = $this->guesser->guessType(Team::class, 'lead')->getOptions();
        $members = $this->guesser->guessType(Team::class, 'members')->getOptions();

        self::assertSame(Developer::class, $lead['class']);
        self::assertFalse($lead['multiple']);
        self::assertSame(Developer::class, $members['class']);
        self::assertTrue($members['multiple']);
    }

    public function testAssociationToATableTypeIsChosenInATable(): void
    {
        $options = $this->guesser->guessType(Team::class, 'skills')->getOptions();

        self::assertSame(Skill::class, $options['class']);
        self::assertSame(Skill::class, $options['table']);
        self::assertTrue($options['multiple']);
        self::assertFalse($options['required']);
        self::assertSame('filter_entity', $options['apply_filter']);
    }

    public function testReturnsNullForUnsupportedOrUnknownProperties(): void
    {
        self::assertNull($this->guesser->guessType(Team::class, 'settings'));
        self::assertNull($this->guesser->guessType(Team::class, 'unknown'));
    }
}
