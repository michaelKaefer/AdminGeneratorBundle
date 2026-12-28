<?php

namespace MichaelKaefer\AdminGeneratorBundle\Tests\Form\Type;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use MichaelKaefer\AdminGeneratorBundle\Form\Type\TableChoiceType;
use MichaelKaefer\AdminGeneratorBundle\Tests\Fixture\Entity\Developer;
use MichaelKaefer\Table\Renderer\TwigRenderer;
use MichaelKaefer\Table\Tables;
use MichaelKaefer\Table\TableType\TableType;
use MichaelKaefer\Table\Twig\TableExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Form\DoctrineOrmExtension;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

final class TableChoiceTypeTest extends TestCase
{
    private EntityManager $em;
    private FormFactoryInterface $formFactory;
    private Environment $twig;

    /**
     * @var list<Developer>
     */
    private array $developers = [];

    protected function setUp(): void
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/Fixture/Entity'], true);
        $config->enableNativeLazyObjects(true);
        $this->em = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
        new SchemaTool($this->em)->createSchema([$this->em->getClassMetadata(Developer::class)]);

        foreach (['a@example.com', 'b@example.com', 'c@example.com'] as $email) {
            $developer = new Developer($email);
            $this->em->persist($developer);
            $this->developers[] = $developer;
        }
        $this->em->flush();

        $tables = Tables::createTableFactoryBuilder();

        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->em);

        $this->formFactory = Forms::createFormFactoryBuilder()
            ->addExtension(new DoctrineOrmExtension($registry))
            ->addType(new TableChoiceType($tables->getTableFactory(), $tables->getTableViewFactory()))
            ->getFormFactory();

        $root = \dirname(__DIR__, 3);
        $loader = new FilesystemLoader([
            \dirname(new \ReflectionClass(FormExtension::class)->getFileName(), 2).'/Resources/views/Form',
        ]);
        $loader->addPath($root.'/templates/bootstrap_5', 'MichaelKaeferAdminGenerator');
        $loader->addPath(\dirname(new \ReflectionClass(Tables::class)->getFileName(), 2).'/templates', 'MichaelKaeferTable');

        $this->twig = new Environment($loader, ['strict_variables' => true]);
        $this->twig->addExtension(new FormExtension());
        $this->twig->addExtension(new TranslationExtension());
        $this->twig->addExtension(new TableExtension(new TwigRenderer($this->twig, [
            '@MichaelKaeferAdminGenerator/table/theme.html.twig',
            '@MichaelKaeferTable/bootstrap_5.html.twig',
        ])));
        $this->twig->addRuntimeLoader(new FactoryRuntimeLoader([
            FormRenderer::class => fn (): FormRenderer => new FormRenderer(new TwigRendererEngine(['@MichaelKaeferAdminGenerator/form/theme.html.twig'], $this->twig)),
        ]));
    }

    public function testRendersTableWithCheckboxes(): void
    {
        $form = $this->createForm(['multiple' => true], [$this->developers[1]]);

        $html = $this->render($form);

        $this->assertStringContainsString('<dialog id="form_developers_dialog"', $html);
        $this->assertSame(3, \substr_count($html, 'type="checkbox" name="form[developers][]"'));
        $this->assertStringContainsString(\sprintf('name="form[developers][]" value="%d" checked="checked"', $this->developers[1]->getId()), $html);
        $this->assertStringNotContainsString(\sprintf('value="%d" checked="checked"', $this->developers[0]->getId()), $html);
    }

    public function testRendersRadioButtonsWithoutModal(): void
    {
        $form = $this->createForm(['multiple' => false, 'modal' => false], $this->developers[0]);

        $html = $this->render($form);

        $this->assertStringNotContainsString('<dialog', $html);
        $this->assertSame(3, \substr_count($html, 'type="radio" name="form[developers]"'));
        $this->assertStringContainsString(\sprintf('value="%d" checked="checked"', $this->developers[0]->getId()), $html);
    }

    public function testRendersPickerWithChosenEntities(): void
    {
        $form = $this->createForm(['multiple' => true, 'url' => '/admin/developer'], [$this->developers[0], $this->developers[2]]);

        $html = $this->render($form);

        $this->assertStringNotContainsString('<dialog', $html);
        $this->assertStringNotContainsString('type="checkbox"', $html);
        $this->assertStringContainsString('data-table-choice data-url="/admin/developer"', $html);
        $this->assertStringContainsString('data-name="form[developers][]" data-multiple="1"', $html);
        $this->assertSame(2, \substr_count($html, 'type="hidden" name="form[developers][]"'));
        $this->assertStringContainsString(\sprintf('data-value="%d" data-label="a@example.com"', $this->developers[0]->getId()), $html);
        $this->assertStringContainsString(\sprintf('data-value="%d" data-label="c@example.com"', $this->developers[2]->getId()), $html);
        $this->assertStringNotContainsString('b@example.com', $html);
        $this->assertStringContainsString('data-table-choice-remove', $html);
    }

    public function testRendersDisabledPickerWithoutRemoveButtons(): void
    {
        $form = $this->createForm(['multiple' => false, 'url' => '/admin/developer', 'disabled' => true], $this->developers[1]);

        $html = $this->render($form);

        $this->assertStringContainsString('data-name="form[developers]" data-multiple="0"', $html);
        $this->assertSame(1, \substr_count($html, 'type="hidden" name="form[developers]"'));
        $this->assertStringNotContainsString('data-table-choice-remove', $html);
        $this->assertStringContainsString('data-table-choice-open disabled="disabled"', $html);
    }

    public function testSubmitEntities(): void
    {
        $form = $this->createForm(['multiple' => true], []);

        $form->submit(['developers' => [(string) $this->developers[0]->getId(), (string) $this->developers[2]->getId()]]);

        $this->assertTrue($form->isValid());
        $this->assertSame([$this->developers[0], $this->developers[2]], $form->get('developers')->getData());
    }

    public function testSubmitIds(): void
    {
        $form = $this->createForm(['multiple' => true, 'as_ids' => true], [$this->developers[1]->getId()]);

        $this->assertStringContainsString(\sprintf('value="%d" checked="checked"', $this->developers[1]->getId()), $this->render($form));

        $form->submit(['developers' => [(string) $this->developers[0]->getId(), (string) $this->developers[2]->getId()]]);

        $this->assertTrue($form->isValid());
        $this->assertSame([$this->developers[0]->getId(), $this->developers[2]->getId()], $form->get('developers')->getData());
    }

    public function testSubmitSingleId(): void
    {
        $form = $this->createForm(['multiple' => false, 'as_ids' => true], null);

        $form->submit(['developers' => (string) $this->developers[2]->getId()]);

        $this->assertTrue($form->isValid());
        $this->assertSame($this->developers[2]->getId(), $form->get('developers')->getData());
    }

    public function testSubmitNothing(): void
    {
        $form = $this->createForm(['multiple' => true, 'as_ids' => true], [$this->developers[1]->getId()]);

        $form->submit([]);

        $this->assertTrue($form->isValid());
        $this->assertSame([], $form->get('developers')->getData());
    }

    public function testSubmitUnknownIdIsInvalid(): void
    {
        $form = $this->createForm(['multiple' => true, 'as_ids' => true], []);

        $form->submit(['developers' => ['999']]);

        $this->assertFalse($form->isValid());
    }

    /**
     * @param array<string, mixed> $options
     */
    private function createForm(array $options, mixed $data): FormInterface
    {
        return $this->formFactory->createNamedBuilder('form', FormType::class, ['developers' => $data])
            ->add('developers', TableChoiceType::class, $options + [
                'class' => Developer::class,
                'em' => $this->em,
                'table' => TableType::class,
                'required' => false,
            ])
            ->getForm();
    }

    private function render(FormInterface $form): string
    {
        return $this->twig->createTemplate('{{ form_widget(form.developers) }}')->render(['form' => $form->createView()]);
    }
}
