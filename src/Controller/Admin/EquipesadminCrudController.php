<?php

namespace App\Controller\Admin;

use AllowDynamicProperties;
use App\Controller\Admin\Filter\CustomCentreFilter;
use App\Controller\Admin\Filter\CustomEditionFilter;
use App\Entity\Centrescia;
use App\Entity\Edition;
use App\Entity\Elevesinter;
use App\Entity\Equipesadmin;
use App\Entity\Fichiersequipes;
use App\Entity\Odpf\OdpfEditionsPassees;
use App\Entity\Odpf\OdpfEquipesPassees;
use App\Entity\Professeurs;
use App\Entity\Uai;
use App\Entity\User;
use App\Form\Type\Admin\CustomCentreFilterType;
use App\Form\Type\CentreType;
use App\Service\Mailer;
use App\Service\Maj_profsequipes;
use App\Service\OdpfRempliEquipesPassees;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Parameter;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Orm\EntityRepository;
use EasyCorp\Bundle\EasyAdminBundle\Provider\AdminContextProvider;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\String\UnicodeString;
use Symfony\Component\Validator\Constraints\File as FileConstraint;
use Twig\Environment;

#[AllowDynamicProperties]
class EquipesadminCrudController extends AbstractCrudController

{
    private RequestStack $requestStack;
    private AdminContextProvider $adminContextProvider;
    private ManagerRegistry $doctrine;
    private Mailer $mailerService;
    private EntityRepository $entityRepository;

    public function __construct(RequestStack         $requestStack,
                                AdminContextProvider $adminContextProvider,
                                ManagerRegistry      $doctrine,
                                Mailer               $mailerService,
                                AdminUrlGenerator    $adminUrlGenerator,
                                EntityRepository     $entityRepository)
    {
        $this->requestStack = $requestStack;;
        $this->adminContextProvider = $adminContextProvider;
        $this->doctrine = $doctrine;
        $this->mailerService = $mailerService;
        $this->adminUrlGenerator = $adminUrlGenerator;
        $this->entityRepository = $entityRepository;
    }

    public static function getEntityFqcn(): string
    {
        return Equipesadmin::class;
    }

    public function configureAssets(Assets $assets): Assets
    {
        return $assets->addJsFile('js/equipesadmin-professeurs.js');
    }

    public function configureCrud(Crud $crud): Crud
    {
        $session = $this->requestStack->getSession();
        $exp = new UnicodeString('<sup>e</sup>');
        $repositoryEdition = $this->doctrine->getManager()->getRepository(Edition::class);
        $editioned = $session->get('edition')->getEd();
        if (new DateTime('now') < $session->get('edition')->getDateouverturesite()) {
            $editioned = $editioned - 1;
        }
        if (isset($_REQUEST['filters']['edition'])) {
            $editionId = $_REQUEST['filters']['edition'];

            $editioned = $repositoryEdition->findOneBy(['id' => $editionId]);
            $crud->setPageTitle('index', 'Liste des équipes de la ' . $editioned . $exp . ' édition');
        }
        if (isset($_REQUEST['lycees'])) {
            $crud->setPageTitle('index', 'Liste des établissements de la ' . $editioned . $exp . ' édition');
            $crud->setPageTitle(Crud::PAGE_EDIT, 'Détails du lycée');
        } else {
            $crud->setPageTitle('index', 'Liste des équipes de la ' . $editioned . $exp . ' édition');
            $crud->setPageTitle(Crud::PAGE_EDIT, 'Détails de l\'équipe');
        }


        $crud->setPageTitle(Crud::PAGE_NEW, 'Ajouter une équipe')
            ->setSearchFields(['id', 'lettre', 'numero', 'titreProjet', 'nomLycee', 'denominationLycee', 'lyceeLocalite', 'lyceeAcademie', 'prenomProf1', 'nomProf1', 'prenomProf2', 'nomProf2', 'uai', 'contribfinance', 'origineprojet', 'recompense', 'partenaire', 'description'])
            ->setPaginatorPageSize(50)
            ->renderContentMaximized()
            ->showEntityActionsInlined()
            ->overrideTemplates(['crud/index' => 'bundles/EasyAdminBundle/indexEntities.html.twig',]);

        return $crud;

    }

    public function index(AdminContext $context)
    {
        $edition = $this->requestStack->getSession()->get('edition');
        $repositoryEdition = $this->doctrine->getRepository(Edition::class);
        if (new Datetime('now') < $this->requestStack->getSession()->get('edition')->getDateouverturesite()) {
            $edition = $repositoryEdition->findOneBy(['ed' => $edition->getEd() - 1]);
        }
        $equipes_inscrites = $this->doctrine->getRepository(Equipesadmin::class)->createQueryBuilder('e')
            ->where('e.edition =:edition')
            ->andWhere('e.inscrite = :inscrite')
            ->andWhere('e.numero < 100')
            ->setParameters(['edition' => $edition, 'inscrite' => 1])
            ->getQuery()->getResult();
        $nbEquipesInscrites = count($equipes_inscrites);
        $equipes_abandon = $this->doctrine->getRepository(Equipesadmin::class)->createQueryBuilder('e')
            ->where('e.edition =:edition')
            ->andWhere('e.inscrite = :inscrite')
            ->andWhere('e.numero < 100')
            ->setParameters(['edition' => $edition, 'inscrite' => 0])
            ->getQuery()->getResult();
        $nbAbandons = count($equipes_abandon);
        $this->requestStack->getSession()->set('bilanEquipes', ['nbEquipes' => $nbEquipesInscrites, 'nbAbandons' => $nbAbandons]);
        return parent::index($context);
    }

    public function configureActions(Actions $actions): Actions
    {   // dd($_REQUEST);
        $session = $this->requestStack->getSession();
        $editionId = 'na';
        $centreId = 'na';
        $selectionnee = 'na';


        $edition = $session->get('edition');

        $editionId = $this->requestStack->getSession()->get('edition')->getId();
        $date = new DateTime('now');
        if ($date < $this->requestStack->getSession()->get('edition')->getDateouverturesite()) {
            $edition = $this->requestStack->getSession()->get('edition');
            $editionId = $this->doctrine->getRepository(Edition::class)->findOneBy(['ed' => $edition->getEd() - 1])->getId();

        }


        if (isset($_REQUEST['filters']['centre'])) {
            $centreId = $_REQUEST['filters']['centre'];

        }
        if (isset($_REQUEST['filters']['edition'])) {
            $editionId = $_REQUEST['filters']['edition'];
            $editon = $this->doctrine->getRepository(Edition::class)->findOneBy(['id' => $editionId]);

        }
        if (isset($_REQUEST['filters']['selectionnee'])) {

            $selectionnee = $_REQUEST['filters']['selectionnee'];

        }

        if (!isset($_REQUEST['lycees'])) {
            $session->set('ideditioncentre_equipes', $editionId . '-' . $centreId . '-' . $selectionnee);

            $tableauexcel = Action::new('equipestableauexcel', 'Créer un tableau excel des équipes', 'fa fa_array')
                ->linkToCrudAction('equipestableauexcel')
                ->createAsGlobalAction();

            //->displayAsButton()->setCssClass('btn btn-primary');

        }
        if (isset($_REQUEST['lycees'])) {

            $session->set('ideditioncentre_etablissements', $editionId . '-' . $centreId);

            $tableauexcel = Action::new('equipestableauexcel', 'Créer un tableau excel des lycées', 'fa fa_array')
                ->linkToCrudAction('etablissementstableauexcel')
                ->createAsGlobalAction();
            //->displayAsButton()->setCssClass('btn btn-primary');
        }
        $extractionAdage = Action::new('extractionAdage')->createAsGlobalAction()
            ->linkToCrudAction('extractionAdage');
        $affecterCentresCia = Action::new('affecterCentresCia', 'Affecter les centres CIA', 'fa fa-map-marker-alt')
            ->createAsGlobalAction()
            ->linkToCrudAction('affecterCentresCia');
        $mettreNbelevesANull = Action::new('mettreNbelevesANull', 'Mettre à null les effectifs sans élèves inscrits', 'fa fa-eraser')
            ->createAsGlobalAction()
            ->linkToCrudAction('mettreNbelevesANull')
            ->setCssClass('btn btn-warning');
        $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_EDIT, Action::INDEX)
            ->add(Crud::PAGE_INDEX, $tableauexcel)
            ->add(Crud::PAGE_INDEX, $extractionAdage)
            ->add(Crud::PAGE_INDEX, $mettreNbelevesANull)
            ->setPermission($extractionAdage, 'ROLE_SUPER_ADMIN')
            ->setPermission($mettreNbelevesANull, 'ROLE_SUPER_ADMIN')
            ->setPermission($affecterCentresCia, 'ROLE_SUPER_ADMIN')
            ->update('index', Action::DELETE, function (Action $action) {
                return $action->setIcon('fa fa-trash-alt')->setLabel(false);
            }
            )
            ->update('index', Action::EDIT, function (Action $action) {
                return $action->setIcon('fa fa-pencil-alt')->setLabel(false);
            }
            )
            ->update('index', Action::DETAIL, function (Action $action) {
                return $action->setIcon('fa fa-eye')->setLabel(false);
            }
            )
            ->setPermission(Action::NEW, 'ROLE_SUPER_ADMIN')
            ->update('index', Action::NEW, function (Action $action) {
                return $action->setLabel('Nouvelle équipe');
            })
            ->setPermission(Action::DELETE, 'ROLE_SUPER_ADMIN')
            ->setPermission(Action::EDIT, 'ROLE_COMITE');
        if (!isset($_REQUEST['lycees'])) {
            $actions->add(Crud::PAGE_INDEX, $affecterCentresCia);
        }
        if (isset($_REQUEST['lycees'])) {
            $actions->remove(Crud::PAGE_INDEX, Action::NEW)
                ->remove(Crud::PAGE_INDEX, Action::DELETE)
                ->remove(Crud::PAGE_INDEX, Action::EDIT);
        }
        return $actions;
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(CustomEditionFilter::new('edition'))
            ->add(CustomCentreFilter::new('centre'))
            ->add('selectionnee');
    }

    public function configureFields(string $pageName): iterable
    {
        $session = $this->requestStack->getSession();
        $listeCentres = $this->doctrine->getManager()->getRepository(Centrescia::class)->findBy(['actif' => true], ['centre' => 'ASC']);;
        if ($pageName === 'edit') {

            $idEquipe = $this->adminContextProvider->getContext()->getRequest()->query->get('entityId');
            $equipe = $this->doctrine->getRepository(Equipesadmin::class)->findOneBy(['id' => $idEquipe]);

            $etablissement = $equipe->getUaiId();
            $listProfs = $this->doctrine->getManager()->getRepository(User::class)->findBy(['uaiId' => $etablissement, 'isActive' => true]);//pour que seuls les profs rattachés au lycée de l'équipe soient proposés dans le choix des profs du formulaire d'édition
            $listeCentres = $this->doctrine->getManager()->getRepository(Centrescia::class)->findBy(['actif' => true], ['centre' => 'ASC']);
        } elseif ($pageName === Crud::PAGE_NEW) {
            $listProfs = $this->getProfesseursPourUai($this->getUaiIdFromSubmittedForm());
        } else {
            $listProfs = [];
            //$listeCentres = [];
        }
        $repositoryUser = $this->doctrine->getManager()->getRepository(User::class);
        $numero = IntegerField::new('numero', 'N°');
        $lettre = ChoiceField::new('lettre')
            ->setChoices(['A' => 'A', 'B' => 'B', 'C' => 'C', 'D' => 'D', 'E' => 'E', 'F' => 'F', 'G' => 'G', 'H' => 'H', 'I' => 'I', 'J' => 'J', 'K' => 'K', 'L' => 'L', 'M' => 'M', 'N' => 'N', 'O' => 'O', 'P' => 'P', 'Q' => 'Q', 'R' => 'R', 'S' => 'S', 'T' => 'T', 'U' => 'U', 'V' => 'V', 'W' => 'W', 'X' => 'X', 'Y' => 'Y', 'Z' => 'Z']);
        $titreProjet = TextField::new('titreProjet', 'Projet');
        $centre = AssociationField::new('centre')->setFormTypeOptions(['choices' => $listeCentres, 'required' => false]);
        $profChoiceLabel = static fn(User $prof): string => sprintf(
            '%s %s (%s)',
            $prof->getPrenom() ?? '',
            $prof->getNom() ?? '',
            $prof->getEmail() ?? ''
        );
        $IdProf1 = AssociationField::new('idProf1', 'Prof1')
            ->renderAsNativeWidget()
            ->setFormTypeOptions(['choices' => $listProfs, 'choice_label' => $profChoiceLabel])
            ->setFormTypeOption('required', false);
        $IdProf2 = AssociationField::new('idProf2', 'Prof2')
            ->renderAsNativeWidget()
            ->setFormTypeOptions(['choices' => $listProfs, 'choice_label' => $profChoiceLabel])
            ->setFormTypeOption('required', false);

        $selectionnee = BooleanField::new('selectionnee');
        $selectionneeForm = BooleanField::new('selectionnee')->renderAsSwitch(false);
        $id = IntegerField::new('id', 'ID')->hideOnIndex();
        $nomLycee = TextField::new('nomLycee', 'Lycée')->setColumns(10);
        $denominationLycee = TextField::new('denominationLycee')->hideOnIndex();
        $lyceeLocalite = TextField::new('lyceeLocalite', 'Ville')->hideOnIndex();
        $lyceeAcademie = TextField::new('lyceeAcademie', 'Académie')->hideOnIndex();
        $lyceeNomAcademie = TextField::new('lyceeNomAcademie', 'Nom/Ville/Académie')->onlyOnIndex();
        $uai = TextField::new('uaiId.uai', 'Code UAI')->setFormTypeOption('required', false);
        $lyceeAdresse = TextField::new('uaiId.adresse', 'Adresse');
        $lyceeCP = TextField::new('uaiId.codePostal', 'Code Postal');
        $lyceePays = TextField::new('uaiId.pays', 'Pays');
        $lyceeEmail = EmailField::new('uaiId.email', 'courriel');
        $contribfinance = ChoiceField::new('contribfinance', 'Contr. finance')->setChoices(['Prof1-avec versement anticipé de la contribution financière' => 'Prof1-avec versement anticipé de la contribution',
            'Prof1-avec remboursement à postériori des frais engagés' => 'Prof1-avec remboursement à postériori des frais engagés',
            'Prof2-avec versement anticipé de la contribution financière' => 'Prof2-avec versement anticipé de la contribution',
            'Prof2-avec remboursement à postériori des frais engagés' => 'Prof2-avec reboursement à postériori des frais engagés',
            'Gestionnaire du lycée' => 'Gestionnaire du lycée',
            'Autre' => 'Autre'
        ]);//TextField::new('contribfinance', 'Contr. finance')->setColumns(1);
        $origineprojet = TextField::new('origineprojet');
        //$recompense = TextField::new('recompense');
        $partenaire = TextField::new('partenaire');
        $createdAt = DateField::new('createdAt', 'Date d\'inscription');
        $description = TextareaField::new('description', 'Description du projet');
        $inscrite = BooleanField::new('inscrite');
        $retiree = BooleanField::new('retiree');
        $uaiId = AssociationField::new('uaiId')->setFormTypeOption('required', false);
        if ($pageName === Crud::PAGE_NEW) {
            $uaiId->setFormTypeOption('attr.data-professeurs-url', $this->generateUrl('admin_equipesadmin_professeurs'));
            $uaiId->setFormTypeOption('attr.onchange', 'chargerProfesseurs(this)');
        }
        $edition = AssociationField::new('edition', 'Edition')->setSortProperty('ed');
        if ($pageName === Crud::PAGE_NEW) {
            $editionEnCours = $this->doctrine->getRepository(Edition::class)->find(
                $session->get('edition')->getId()
            );
            $edition->setFormTypeOption('data', $editionEnCours);
        }
        $editionEd = TextareaField::new('edition.ed', 'Edition');
        $centreCentre = AssociationField::new('centre', 'Centre CIA');
        $lycee = TextareaField::new('Lycee');

        $nbeleves = IntegerField::new('nbeleves', 'Nbre elev');
        $idAdage = IntegerField::new('idAdage')->hideOnIndex();
        $uploadedAt = DateField::new('uploadedAt');
        $createdAt = DateField::new('createdAt');
        //dd($this->adminContextProvider->getContext());
        //dd($this->adminContextProvider->getContext()->getRequest()->attributes->get('_controller')[1]=='detail');


        if (Crud::PAGE_INDEX === $pageName) {
            if ($this->adminContextProvider->getContext()->getRequest()->query->get('lycees')) {

                return [$lyceePays, $lyceeAcademie, $nomLycee, $lyceeAdresse, $lyceeCP, $lyceeLocalite, $uai];
            } else {
                return [$numero, $lettre, $centreCentre, $titreProjet, $IdProf1, $IdProf2, $lyceeNomAcademie, $selectionnee, $nbeleves, $inscrite, $createdAt];
            }
        } elseif (Crud::PAGE_DETAIL === $pageName) {

            if ($this->adminContextProvider->getContext()->getRequest()->query->get('menuIndex') == 7) {

                return [$editionEd, $lyceePays, $lyceeAcademie, $nomLycee, $lyceeAdresse, $lyceeLocalite, $lyceeCP, $lyceePays, $lyceeEmail, $uai, $retiree];
            } else {

                return [$id, $lettre, $numero, $centre, $titreProjet, $description, $selectionnee, $nomLycee, $denominationLycee, $lyceeLocalite, $lyceePays, $lyceeAcademie, $IdProf1, $IdProf2, $contribfinance, $origineprojet, $partenaire, $createdAt, $uploadedAt, $uai, $idAdage];
            }
        } elseif (Crud::PAGE_NEW === $pageName) {
            return [$edition, $numero, $lettre, $uaiId, $lyceeAcademie, $titreProjet, $centre, $IdProf1, $IdProf2, $idAdage];
        } elseif (Crud::PAGE_EDIT === $pageName) {
            return [$edition, $numero, $lettre, $uaiId, $lyceeAcademie, $lyceeLocalite, $titreProjet, $nbeleves, $centre, $selectionneeForm, $IdProf1, $IdProf2, $inscrite, $description, $contribfinance, $partenaire, $retiree, $uploadedAt, $createdAt, $idAdage];
        }

    }

    #[Route('/admin/equipesadmin/professeurs', name: 'admin_equipesadmin_professeurs', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function professeursPourEtablissement(Request $request): JsonResponse
    {
        $uaiId = $request->query->getInt('uaiId');
        if ($uaiId <= 0) {
            return new JsonResponse(['error' => 'Un établissement valide est requis.'], Response::HTTP_BAD_REQUEST);
        }

        $uai = $this->doctrine->getRepository(Uai::class)->find($uaiId);
        if ($uai === null) {
            return new JsonResponse(['error' => 'Établissement introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $professeurs = array_map(
            static fn(User $professeur): array => [
                'id' => $professeur->getId(),
                'label' => sprintf(
                    '%s %s (%s)',
                    $professeur->getPrenom() ?? '',
                    $professeur->getNom() ?? '',
                    $professeur->getEmail() ?? ''
                ),
            ],
            $this->getProfesseursPourUai($uai)
        );

        return new JsonResponse($professeurs);
    }

    private function getProfesseursPourUai(?Uai $uai): array
    {
        if ($uai === null) {
            return [];
        }

        $users = $this->doctrine->getRepository(User::class)->findBy(
            ['uaiId' => $uai, 'isActive' => true],
            ['nom' => 'ASC', 'prenom' => 'ASC']
        );

        return $users;
    }

    private function getUaiIdFromSubmittedForm(): ?Uai
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return null;
        }

        $formData = $request->request->all()['Equipesadmin'] ?? [];
        $uaiId = is_array($formData) ? filter_var($formData['uaiId'] ?? null, FILTER_VALIDATE_INT) : false;
        if ($uaiId === false || $uaiId === null || $uaiId <= 0) {
            return null;
        }

        return $this->doctrine->getRepository(Uai::class)->find($uaiId);
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $session = $this->requestStack->getSession();
        $edition = $session->get('edition');
        $repositoryEdition = $this->doctrine->getRepository(Edition::class);
        if (new Datetime('now') < $session->get('edition')->getDateouverturesite()) {
            $edition = $repositoryEdition->findOneBy(['ed' => $edition->getEd() - 1]);
        }
        $repositoryCentrescia = $this->doctrine->getManager()->getRepository(Centrescia::class);
        $qb = $this->entityRepository->createQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->andWhere('entity.edition = :edition')
            //->andWhere('e.numero <:value')
            ->setParameter('edition', $edition);
        //->setParameter('value', 100);;
        if (isset($_REQUEST['filters'])) {
            if (isset($_REQUEST['filters']['edition'])) {
                $editionId = $_REQUEST['filters']['edition'];

                $editioned = $repositoryEdition->findOneBy(['id' => $editionId]);
                $qb->andWhere('entity.edition = :edition')
                    ->setParameter('edition', $editioned);
            }

            if (isset($_REQUEST['filters']['centre'])) {
                $idCentre = $_REQUEST['filters']['centre'];
                $centre = $repositoryCentrescia->findOneBy(['id' => $idCentre]);
                $session->set('titrecentre', $centre);
                $qb->andWhere('entity.centre = :centre')
                    ->setParameter('centre', $centre);
            }
            if (isset($_REQUEST['filters']['selectionnee'])) {
                $selectionnee = $_REQUEST['filters']['selectionnee'];
                $qb->andWhere('entity.selectionnee = :selectionnee')
                    ->setParameter('selectionnee', $selectionnee);
            }

        }
        if ($this->adminContextProvider->getContext()->getRequest()->query->get('lycees')) {
            $qb->groupBy('entity.uai');
        } else {
            $date = new \datetime('now');
            if ($date > $session->get('edition')->getDateclotureinscription()) {
                $qb->addOrderBy('entity.numero', 'ASC');
            }
            if ($date <= $session->get('edition')->getDateclotureinscription()) {
                $qb->addOrderBy('entity.numero', 'DESC');
            }
            if ($date > $session->get('edition')->getDatelimnat()) {
                $qb->addOrderBy('entity.lettre', 'ASC');
            }
        }
        if (isset($_REQUEST['sort'])) {
            $qb->resetDQLPart('orderBy');
            $sort = $_REQUEST['sort'];
            if (key($sort) === 'lettre') {
                $qb->addOrderBy('entity.lettre', $sort['lettre']);
            }
            if (key($sort) == 'numero') {
                $qb->addOrderBy('entity.numero', $sort['numero']);
            }
            if (key($sort) == 'selectionnee') {
                $qb->addOrderBy('entity.selectionnee', $sort['selectionnee'])
                    ->addOrderBy('entity.lettre', 'ASC');
            }
            if (key($sort) == 'lyceeAcademie') {
                $qb->addOrderBy('entity.lyceeAcademie', $sort['lyceeAcademie'])
                    ->addOrderBy('entity.nomLycee', 'ASC');
            }
            if (key($sort) == 'createdAt') {
                $qb->addOrderBy('entity.createdAt', $sort['createdAt']);
            }
            if (key($sort) == 'centre') {
                $qb->join('entity.centre', 'c')
                    ->addOrderBy('c.centre', $sort['centre']);
            }
        }

        return $qb;
    }

    /*  public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
      {
          $edition= $this->requestStack->getSession()->get('edition');
          if (date('now')<$this->requestStack->getSession()->get('dateouverturesite')){
              $edition=$this->doctrine->getRepository(Edition::class)->findOneBy(['ed'=>$edition->getEd()-1]);

          }

          $response = $this->container->get(EntityRepository::class)->createQueryBuilder($searchDto, $entityDto, $fields, $filters);

          if ($filters===null) {
              $response->andWhere('entity.edition =:edition')
                  ->setParameter('edition', $edition);
          }

          return $response;
          //return parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters); // TODO: Change the autogenerated stub
      }
    */

    #[Route("/Admin/EquipesadminCrud/equipes_tableau_excel,{ideditioncentre}", name: "equipes_tableau_excel")]
    public function equipestableauexcel(?string $ideditioncentre = null)
    {
        $ideditioncentre ??= $this->requestStack->getSession()->get('ideditioncentre_equipes');

        $idedition = explode('-', $ideditioncentre)[0];
        $idcentre = explode('-', $ideditioncentre)[1];

        if (isset(explode('-', $ideditioncentre)[2])) {
            $selectionnee = explode('-', $ideditioncentre)[2];

        };

        $repositoryEleve = $this->doctrine->getRepository(Elevesinter::class);
        $repositoryCentre = $this->doctrine->getRepository(Centrescia::class);
        $repositoryProf = $this->doctrine->getRepository(User::class);
        $repositoryEdition = $this->doctrine->getRepository(Edition::class);
        $repositoryEquipes = $this->doctrine->getRepository(Equipesadmin::class);
        $edition = $repositoryEdition->findOneBy(['id' => $idedition]);


        $queryBuilder = $repositoryEquipes->createQueryBuilder('e')
            //->andWhere('e.inscrite = TRUE')
            ->andWhere('e.edition =:edition')
            ->setParameter('edition', $edition)
            ->andWhere('e.numero < 100');

        if ($selectionnee == 1) {
            $queryBuilder->addOrderBy('e.lettre', 'ASC');
        } else {
            $queryBuilder->addOrderBy('e.numero', 'ASC');
        }
        if (($idcentre != 0) and ($idcentre !== 'na')) {
            $centre = $repositoryCentre->findOneBy(['id' => $idcentre]);

            $queryBuilder
                ->andWhere('e.centre =:centre')
                ->setParameter('centre', $centre);

        }
        if (($selectionnee != 'na')) {

            $queryBuilder
                ->andWhere('e.selectionnee  = 1');

        }
        if ($edition != null) {
            $queryBuilder->andWhere('e.edition =:edition')
                ->setParameter('edition', $edition);

            $numEdition = $edition->getEd() . "e édition";
        } else {
            $queryBuilder->leftJoin('e.edition', 'ed')
                ->OrderBy('ed.ed', 'ASC');
            $numEdition = '';
        }
        $liste_equipes = $queryBuilder->getQuery()->getResult();

        //dd($edition);
        $dateCreation = new \DateTimeImmutable();
        $dateCreationTableau = $dateCreation->format('Y-m-d_H-i-s');
        $nomFichier = 'equipes_' . $dateCreationTableau . '.xls';
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator("Olymphys")
            ->setLastModifiedBy("Olymphys")
            ->setTitle("CN  " . $numEdition . " -Tableau destiné au comité - " . $dateCreation->format('Y-m-d H:i:s'))
            ->setSubject("Tableau destiné au comité")
            ->setDescription("Office 2007 XLSX liste des équipes")
            ->setKeywords("Office 2007 XLSX")
            ->setCategory("Test result file");

        $sheet = $spreadsheet->getActiveSheet();
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'R', 'S', 'T', 'U', 'V'] as $letter) {
            $sheet->getColumnDimension($letter)->setAutoSize(true);
        }

        $ligne = 1;

        $sheet
            ->setCellValue('A' . $ligne, 'Idequipe')
            ->setCellValue('B' . $ligne, 'Edition')
            ->setCellValue('C' . $ligne, 'Année')
            ->setCellValue('D' . $ligne, 'Centre')
            ->setCellValue('E' . $ligne, 'nom équipe')
            ->setCellValue('F' . $ligne, 'Numéro')
            ->setCellValue('G' . $ligne, 'Lettre')
            ->setCellValue('H' . $ligne, 'inscrite')
            ->setCellValue('I' . $ligne, 'sélectionnée')
            ->setCellValue('J' . $ligne, 'Nom du lycée')
            ->setCellValue('K' . $ligne, 'Commune')
            ->setCellValue('L' . $ligne, 'Académie')
            ->setCellValue('M' . $ligne, 'uai')
            ->setCellValue('N' . $ligne, 'Description')
            ->setCellValue('O' . $ligne, 'Origine du projet')
            ->setCellValue('P' . $ligne, 'Contribution financière à ')
            ->setCellValue('Q' . $ligne, 'Prof 1')
            ->setCellValue('R' . $ligne, 'mail prof1')
            ->setCellValue('S' . $ligne, 'Encadrant 2')
            ->setCellValue('T' . $ligne, 'mail encadrant 2')
            ->setCellValue('U' . $ligne, 'Nombre d\'élèves')
            ->setCellValue('V' . $ligne, 'Date de création');

        $ligne += 1;
        $styleArray = ['strikethrough' => 'on'];
        foreach ($liste_equipes as $equipe) {
            $nbEleves = count($repositoryEleve->findBy(['equipe' => $equipe]));
            $idprof1 = $equipe->getIdProf1();
            $idprof2 = $equipe->getIdProf2();
            $prof1 = $repositoryProf->findOneBy(['id' => $idprof1]);
            $prof2 = $repositoryProf->findOneBy(['id' => $idprof2]);
            $uai = $equipe->getUaiId();

            $sheet->setCellValue('A' . $ligne, $equipe->getId())
                ->setCellValue('B' . $ligne, $equipe->getEdition()->getEd())
                ->setCellValue('C' . $ligne, $equipe->getEdition()->getAnnee());
            if ($equipe->getCentre() != null) {
                $sheet->setCellValue('D' . $ligne, $equipe->getCentre()->getCentre());
            }
            $sheet->setCellValue('E' . $ligne, $equipe->getTitreprojet())
                ->setCellValue('F' . $ligne, $equipe->getNumero())
                ->setCellValue('G' . $ligne, $equipe->getLettre())
                ->setCellValue('H' . $ligne, $equipe->getInscrite());
            if ($equipe->getInscrite() == 0) {
                $range = 'A' . strval($ligne) . ':W' . strval($ligne);
                $sheet->getStyle($range)->getFont()->setStrikethrough(true);

            }
            $sheet->setCellValue('I' . $ligne, $equipe->getSelectionnee())
                ->setCellValue('J' . $ligne, $uai->getNom())
                ->setCellValue('K' . $ligne, $uai->getCommune())
                ->setCellValue('L' . $ligne, $uai->getAcademie())
                ->setCellValue('M' . $ligne, $uai->getUai())
                ->setCellValue('N' . $ligne, $equipe->getDescription())
                ->setCellValue('O' . $ligne, $equipe->getOrigineprojet())
                ->setCellValue('P' . $ligne, $equipe->getContribfinance())
                ->setCellValue('Q' . $ligne, $prof1->getNomPrenom())
                ->setCellValue('R' . $ligne, $prof1->getEmail());
            if ($prof2 != null) {
                $sheet->setCellValue('S' . $ligne, $prof2->getNomPrenom())
                    ->setCellValue('T' . $ligne, $prof2->getEmail());
            }
            $sheet->setCellValue('U' . $ligne, $nbEleves)
                ->setCellValue('V' . $ligne, $equipe->getCreatedAt());
            $ligne += 1;
        }
        $sheet->getColumnDimension('E')->setAutoSize(false);
        $sheet->getColumnDimension('E')->setWidth(40);
        $sheet->getColumnDimension('N')->setAutoSize(false);
        $sheet->getColumnDimension('N')->setWidth(40);
        $sheet->getColumnDimension('O')->setAutoSize(false);
        $sheet->getColumnDimension('O')->setWidth(20);
        $sheet->getColumnDimension('P')->setAutoSize(false);
        $sheet->getColumnDimension('P')->setWidth(12.0, 'cm');
        $sheet->getColumnDimension('Q')->setAutoSize(false);
        $sheet->getColumnDimension('Q')->setWidth(8.0, 'cm');
        $sheet->setAutoFilter('A1:V' . max(1, $ligne - 1));
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="' . $nomFichier . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet);
        //$writer= PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');
        //$writer =  \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet);
        // $writer =IOFactory::createWriter($spreadsheet, 'Xlsx');
        ob_end_clean();
        $writer->save('php://output');

    }


    #[Route("/Admin/EquipesadminCrud/etablissements_tableau_excel,{ideditioncentre}", name: "etablissements_tableau_excel")]
    public function etablissementstableauexcel(?string $ideditioncentre = null)
    {
        $ideditioncentre ??= $this->requestStack->getSession()->get('ideditioncentre_etablissements');
        $idedition = explode('-', $ideditioncentre)[0];
        $idcentre = explode('-', $ideditioncentre)[1];


        $repositoryCentre = $this->doctrine->getRepository(Centrescia::class);

        $repositoryEdition = $this->doctrine->getRepository(Edition::class);
        $repositoryEquipes = $this->doctrine->getRepository(Equipesadmin::class);
        $edition = $repositoryEdition->findOneBy(['id' => $idedition]);


        $queryBuilder = $repositoryEquipes->createQueryBuilder('e')
            ->andWhere('e.inscrite = TRUE')
            ->groupBy('e.nomLycee');
        if ($idedition != 0) {
            $queryBuilder->andWhere('e.edition =:edition')
                ->setParameter('edition', $edition);
        }
        $queryBuilder->andWhere('e.numero < 100');


        if (($idcentre != 0) and ($idcentre != 'na')) {
            $centre = $repositoryCentre->findOneBy(['id' => $idcentre]);
            $queryBuilder
                ->andWhere('e.centre =:centre')
                ->setParameter('centre', $centre)
                ->addOrderBy('e.edition', 'ASC');
        }


        $liste_lycees = $queryBuilder->getQuery()->getResult();
        if ($edition != null) {
            $numEdition = $edition->getEd() . "e édition";
        } else {
            $numEdition = '';
        }

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator("Olymphys")
            ->setLastModifiedBy("Olymphys")
            ->setTitle("CN  " . $numEdition . " -Tableau destiné au comité")
            ->setSubject("Tableau destiné au comité")
            ->setDescription("Office 2007 XLSX liste des établissements")
            ->setKeywords("Office 2007 XLSX")
            ->setCategory("Test result file");

        $sheet = $spreadsheet->getActiveSheet();
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'R', 'S', 'T'] as $letter) {
            $sheet->getColumnDimension($letter)->setAutoSize(true);
        }

        $ligne = 1;

        $sheet
            ->setCellValue('A' . $ligne, 'Edition')
            ->setCellValue('B' . $ligne, 'lycée')
            ->setCellValue('C' . $ligne, 'nom')
            ->setCellValue('D' . $ligne, 'Adresse')
            ->setCellValue('E' . $ligne, 'Code Postal')
            ->setCellValue('F' . $ligne, 'Commune')
            ->setCellValue('G' . $ligne, 'Académie')
            ->setCellValue('H' . $ligne, 'UAI');

        $ligne += 1;

        foreach ($liste_lycees as $lycee) {
            $uai = $lycee->getUaiId();

            $sheet->setCellValue('A' . $ligne, $lycee->getEdition())
                ->setCellValue('B' . $ligne, $uai->getDenominationPrincipale())
                ->setCellValue('C' . $ligne, $uai->getNom())
                ->setCellValue('D' . $ligne, $uai->getAdresse())
                ->setCellValue('E' . $ligne, $uai->getCodePostal())
                ->setCellValue('F' . $ligne, $uai->getCommune())
                ->setCellValue('G' . $ligne, $uai->getAcademie())
                ->setCellValue('H' . $ligne, $uai->getUai());

            $ligne += 1;
        }

        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="lycées.xls"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet);
        //$writer= PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');
        //$writer =  \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet);
        // $writer =IOFactory::createWriter($spreadsheet, 'Xlsx');
        ob_end_clean();
        $writer->save('php://output');

    }

    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {   //il faut supprimer les autorisations photos des élèves, les élèves, les fichiers de l'équipe et supprimer l'équipe de la table professeur avant de supprimer l'équipe
        $listeEleves = $this->doctrine->getRepository(Elevesinter::class)->createQueryBuilder('el')
            ->where('el.equipe =:equipe')
            ->setParameter('equipe', $entityInstance)
            ->getQuery()->getResult();
        $fichiers = $this->doctrine->getRepository(Fichiersequipes::class)->createQueryBuilder('f')
            ->where('f.equipe =:equipe')
            ->setParameter('equipe', $entityInstance)
            ->getQuery()->getResult();;
        $profs = $this->doctrine->getRepository(Professeurs::class)
            ->createQueryBuilder('p')
            ->leftJoin('p.equipes', 'eq')
            ->where('eq =:equipe')
            ->setParameter('equipe', $entityInstance)
            ->getQuery()->getResult();;

        if ($listeEleves) {
            foreach ($listeEleves as $eleve) {
                if ($eleve->getAutorisationphotos()) {
                    $autorisation = $eleve->getAutorisationphotos();
                    $eleve->setAutorisationphotos(null);
                    $entityManager->remove($autorisation);
                    $entityManager->flush();
                }
                $entityManager->remove($eleve);
                $entityManager->flush();
            }
        }
        if ($fichiers) {
            foreach ($fichiers as $fichier) {
                $entityManager->remove($fichier);
                $entityManager->flush();
            }
        }
        if ($profs) {
            foreach ($profs as $prof) {
                $prof->removeEquipe($entityInstance);
                $entityManager->persist($prof);
                $entityManager->flush();
            }
        }
        $entityManager->remove($entityInstance);
        $entityManager->flush();
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $uai = $entityInstance->getUaiId();
        if ($uai !== null) {
            $entityInstance->setUai($uai->getUai());
            $entityInstance->setNomLycee($uai->getNom());
            $entityInstance->setLyceeLocalite($uai->getCommune());
            $entityInstance->setLyceeAcademie($uai->getAcademie());
            $maj_profsequipes = new Maj_profsequipes($this->doctrine);
            $maj_profsequipes->maj_profsequipes($entityInstance);
        }
        $rempliOdpfEquipesPassees = new OdpfRempliEquipesPassees($this->doctrine);
        $rempliOdpfEquipesPassees->OdpfRempliEquipePassee($entityInstance);
        $entityInstance->setUploadedAt(new \DateTime());
        parent::updateEntity($entityManager, $entityInstance); // TODO: Change the autogenerated stub
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $uai = $entityInstance->getUaiId();
        $edition = $entityInstance->getEdition();
        if ($uai !== null) {//pour les équipes inscrites directement par l'admin (étranger)
            $entityInstance->setUai($uai->getUai());
            $entityInstance->setNomLycee($uai->getNom());
            $entityInstance->setLyceeLocalite($uai->getCommune());
            $entityInstance->setLyceeAcademie($uai->getAcademie());
            $entityInstance->setNomProf1($entityInstance->getIdProf1()->getNom());

            $entityInstance->setPrenomProf1($entityInstance->getIdProf1()->getNom());
            if ($entityInstance->getIdProf2() !== null) {
                $entityInstance->setNomProf2($entityInstance->getIdProf2()->getNom());
                $entityInstance->setPrenomProf2($entityInstance->getIdProf2()->getPrenom());
            }
            $maj_profsequipes = new Maj_profsequipes($this->doctrine);

            if ($this->adminContextProvider->getContext()->getRequest()->query->get('crudAction') !== 'new') {
                $maj_profsequipes->maj_profsequipes($entityInstance);
            } else {
                $listeEquipes = $this->doctrine->getRepository(Equipesadmin::class)->findBy(['edition' => $edition]);
                if (count($listeEquipes) == 0) {//Pour la première équipe qui s'inscrit
                    $numero = 1;
                    $entityInstance->setNumero($numero);
                } else {
                    $i = 0;
                    foreach ($listeEquipes as $equipelist) {
                        $numero[$i] = $equipelist->getNumero();
                        $i = $i + 1;
                    }
                    $maxNumero = max($numero);
                    $numero = $maxNumero + 1;
                    $entityInstance->setNumero($numero);
                }


            }

        } else {//equipes technique
            //pour les cia
            if ($entityInstance->getCentre() != null) {
                $entityInstance->setLyceeLocalite($entityInstance->getCentre()->getCentre());
            } else {//Concours national

                $entityInstance->setSelectionnee(true);
            }

        }
        $rempliOdpfEquipesPassees = new OdpfRempliEquipesPassees($this->doctrine);
        $rempliOdpfEquipesPassees->OdpfRempliEquipePassee($entityInstance);

        parent::persistEntity($entityManager, $entityInstance);
        //l'envoi du mail de confirmation au prof1 est effectué via l'évènement afterPersistEntity du EasyAdminSubsciber

    }

    public function affecterCentresCia(Request $request): Response
    {
        $form = $this->createFormBuilder()
            ->add('fichier', FileType::class, [
                'label' => 'Fichier Excel des affectations CIA',
                'required' => true,
                'attr' => ['accept' => '.xlsx,.xls'],
                'constraints' => [
                    new FileConstraint(
                        extensions: ['xls', 'xlsx'],
                        extensionsMessage: 'Veuillez sélectionner un fichier Excel au format .xls ou .xlsx.'
                    ),
                ],
            ])
            ->add('Valider', SubmitType::class, ['label' => 'Affecter les centres'])
            ->getForm();
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('bundles/EasyAdminBundle/affecterCentresCia.html.twig', [
                'form' => $form->createView(),
            ]);
        }

        $edition = $this->getEditionDuTableau();
        if ($edition === null) {
            $this->addFlash('danger', 'Impossible de déterminer l’édition courante.');
            return $this->redirectVersIndexEquipes();
        }

        $fichier = $form->get('fichier')->getData();
        $worksheet = IOFactory::load($fichier->getPathname())->getSheetByName('34_affectations-1');
        if ($worksheet === null) {
            $this->addFlash('danger', 'La feuille « 34_affectations-1 » est absente du fichier des affectations CIA.');
            return $this->redirectVersIndexEquipes();
        }

        $slugger = new AsciiSlugger();
        $normaliserCentre = static fn(?string $nom): string => strtolower($slugger->slug(trim($nom ?? ''))->toString());
        $centresParSlug = [];
        foreach ($this->doctrine->getRepository(Centrescia::class)->findAll() as $centre) {
            $slug = $normaliserCentre($centre->getCentre());
            if ($slug !== '') {
                $centresParSlug[$slug][] = $centre;
            }
        }

        if ($centresParSlug === []) {
            $this->addFlash('danger', 'Aucun centre CIA n’est enregistré pour l’édition ' . $edition->getEd() . '.');
            return $this->redirectVersIndexEquipes();
        }

        $affectationsParNumero = [];
        $numerosExcelDupliques = [];
        $centresInconnus = [];
        $centresAmbigus = [];
        for ($row = 2, $lastRow = $worksheet->getHighestDataRow(); $row <= $lastRow; ++$row) {
            $numeroValue = $worksheet->getCell([4, $row])->getValue();
            if (!is_numeric($numeroValue) || (float)$numeroValue <= 0 || (float)$numeroValue !== (float)(int)$numeroValue) {
                continue;
            }

            $numero = (int)$numeroValue;
            $nomCentre = trim((string)$worksheet->getCell([1, $row])->getValue());
            $slugCentre = $normaliserCentre($nomCentre);
            $centresCorrespondants = $centresParSlug[$slugCentre] ?? [];
            if (count($centresCorrespondants) !== 1) {
                if ($centresCorrespondants === []) {
                    $centresInconnus[$nomCentre] = true;
                } else {
                    $centresAmbigus[$nomCentre] = true;
                }
                continue;
            }

            if (isset($affectationsParNumero[$numero])) {
                $numerosExcelDupliques[$numero] = true;
                unset($affectationsParNumero[$numero]);
                continue;
            }
            if (!isset($numerosExcelDupliques[$numero])) {
                $affectationsParNumero[$numero] = $centresCorrespondants[0];
            }
        }

        $equipesParNumero = [];
        foreach ($this->doctrine->getRepository(Equipesadmin::class)->findBy(['edition' => $edition]) as $equipe) {
            if ($equipe->getNumero() !== null) {
                $equipesParNumero[$equipe->getNumero()][] = $equipe;
            }
        }

        $equipesAffectees = 0;
        $numerosSansEquipe = [];
        foreach ($affectationsParNumero as $numero => $centre) {
            $equipesCorrespondantes = $equipesParNumero[$numero] ?? [];
            if (count($equipesCorrespondantes) !== 1) {
                $numerosSansEquipe[] = $numero;
                continue;
            }
            $equipesCorrespondantes[0]->setCentre($centre);
            ++$equipesAffectees;
        }

        $this->doctrine->getManager()->flush();
        $this->addFlash('success', $equipesAffectees . ' équipe(s) affectée(s) au centre CIA pour l’édition ' . $edition->getEd() . '.');

        $equipesSansAffectation = array_diff(array_keys($equipesParNumero), array_keys($affectationsParNumero));
        $details = [];
        if ($numerosSansEquipe !== []) {
            $details[] = 'Numéros sans équipe unique en base : ' . implode(', ', $numerosSansEquipe);
        }
        if ($equipesSansAffectation !== []) {
            $details[] = 'Équipes sans affectation dans le fichier : ' . implode(', ', $equipesSansAffectation);
        }
        if ($numerosExcelDupliques !== []) {
            $details[] = 'Numéros présents plusieurs fois dans le fichier : ' . implode(', ', array_keys($numerosExcelDupliques));
        }
        if ($centresInconnus !== []) {
            $details[] = 'Centres sans correspondance : ' . implode(', ', array_keys($centresInconnus));
        }
        if ($centresAmbigus !== []) {
            $details[] = 'Centres avec plusieurs correspondances : ' . implode(', ', array_keys($centresAmbigus));
        }
        if ($details !== []) {
            $this->addFlash('warning', implode(' — ', $details));
        }

        return $this->redirectVersIndexEquipes();
    }

    private function getEditionDuTableau(): ?Edition
    {
        $edition = $this->requestStack->getSession()->get('edition');
        if (!$edition instanceof Edition) {
            return null;
        }

        $dateOuverture = $edition->getDateOuvertureSite();
        if ($dateOuverture !== null && new DateTime('now') < $dateOuverture) {
            return $this->doctrine->getRepository(Edition::class)->findOneBy(['ed' => (int)$edition->getEd() - 1]);
        }

        return $edition;
    }

    private function redirectVersIndexEquipes(): Response
    {
        $url = $this->adminUrlGenerator->setDashboard(DashboardController::class)
            ->setController(self::class)
            ->setAction(Action::INDEX)
            ->generateUrl();

        return $this->redirect($url);
    }

    public function mettreNbelevesANull(): Response
    {
        $equipesSansEleves = $this->doctrine->getRepository(Equipesadmin::class)
            ->createQueryBuilder('e')
            ->where('e.nbeleves IS NOT NULL')
            ->andWhere('NOT EXISTS (
                SELECT el.id
                FROM App\Entity\Elevesinter el
                WHERE el.equipe = e
            )')
            ->getQuery()
            ->getResult();

        foreach ($equipesSansEleves as $equipe) {
            $equipe->setNbeleves(null);
        }

        $this->doctrine->getManager()->flush();
        $this->addFlash('success', sprintf(
            'Le nombre d’élèves a été mis à null pour %d équipe(s) sans élève inscrit.',
            count($equipesSansEleves)
        ));

        return $this->redirectVersIndexEquipes();
    }

    public function extractionAdage(Request $request, UserPasswordHasherInterface $passwordHasher, MailerInterface $mailer, Environment $twig)
    {//Importe les données adage depuis le tableau excel
        $repoUser = $this->doctrine->getRepository(User::class);
        $sluger = new AsciiSlugger();
        $mailerUtil = new Mailer(
            $mailer,
            $twig,
            $this->requestStack,
            $this->doctrine->getRepository(Elevesinter::class)
        );
        $form = $this->createFormBuilder()
            ->add('fichier', FileType::class, ['required' => true])
            ->add('Valider', SubmitType::class)
            ->getForm();
        $edition = $this->doctrine->getRepository(Edition::class)->find($this->requestStack->getSession()->get('edition')->getId());

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {

            $fichier = $form->get('fichier')->getData();
            $spreadsheet = IOFactory::load($fichier);
            $worksheet = $spreadsheet->getActiveSheet();
            $highestRow = $worksheet->getHighestDataRow() - 1;//car la dernière ligne du tableau ne correspond pas à une équipe mais comporte TOTAL = nb equipe

            for ($row = 2; $row <= $highestRow; ++$row) {
                //1     2	            3     4	      5	        6	         7	        8	        9	            10	    11	                        12	        13	      14	15	            16	          17	       18	19  20    21	      22	 23	        24	        25	            26	        27	         28	     29	            30                      31	         32	               33               34	                 35	          36	                37	                   38             39              40
                //ID	DATE CREATION	UAI	DEGRE	SECTEUR	CIRCONSCRIPTION	TYPE	MINISTÈRE	DENOMINATION	COMMUNE	COMMUNAUTE D'AGGLOMERATION	DEPARTEMENT	ACADEMIE	REGION	REP	CHEF ETAB / DIRECTEUR	COURRIEL	ADRESSE	CP	TEL	SIRET	DECLINAISON	TITRE	DOMAINE 1	DOMAINE 2	COORDONNATEUR	COURRIEL	  CLASSE1   CLASSE2       EFFECTIF	         PARTENAIRE 1	PARTENAIRE 2	AUTRE PARTENAIRE	NOMBRE DE CLASSES	AVIS CHEF ETAB / IEN	OBSERVATIONS	AVIS COMMISSION	OBSERVATIONS	FINANCEMENT DEMANDE   ETAT

                $listeEquipes = $this->doctrine->getRepository(Equipesadmin::class)->findBy(['edition' => $edition], ['numero' => 'ASC']);
                $mailprof1 = $worksheet->getCell([27, $row])->getValue();
                if ($mailprof1 != null) {
                    $prof = $repoUser->findOneBy(['email' => $mailprof1]);
                    if ($prof == null) {
                        $prof = $repoUser->findOneBy(['contact' => $mailprof1]);//Pour retouver le professeur à partir de son mail contact qui peut être un mail académique
                    }
                    $uai = $worksheet->getCell([3, $row])->getValue();
                    $etablissement = $this->doctrine->getRepository(Uai::class)->findOneBy(['uai' => $uai]);
                    if ($etablissement == null) {//Nouvel établissement pas encore dans notre table uai
                        $etablissement = new Uai();
                        $etablissement->setUai($uai);
                    }

                    //on réécrit les données de l'établissement s'il existe déjà, on suppose que les données adage sont plus à jour que nos données
                    $etablissement->setNom($worksheet->getCell([9, $row])->getValue());
                    $etablissement->setCourriel($worksheet->getCell([17, $row])->getValue());
                    $etablissement->setProviseur($worksheet->getCell([16, $row])->getValue());
                    $etablissement->setAdresse($worksheet->getCell([18, $row])->getValue());
                    $etablissement->setCodePostal($worksheet->getCell([19, $row])->getValue());
                    $etablissement->setCommune($worksheet->getCell([10, $row])->getValue());
                    $etablissement->setAcademie($worksheet->getCell([13, $row])->getValue());
                    $etablissement->setTel($worksheet->getCell([20, $row])->getValue());
                    $this->doctrine->getManager()->persist($etablissement);
                    $this->doctrine->getManager()->flush();

                    if ($prof == null)//Pour retouver le professeur à partir de son uai et de son nom si son compte olymphys a un email non académique
                    {
                        $nomProf = explode(' ', $worksheet->getCell([26, $row])->getValue())[1];
                        $prenomProf = explode(' ', $worksheet->getCell([26, $row])->getValue())[2];
                        $prof = $repoUser->findOneBy(['prenom' => $prenomProf, 'nom' => $nomProf, 'uaiId' => $etablissement]);
                        if ($prof != null) {//On garde le login initial du professeur mais on ajoute dans contact son adresse académique
                            $prof->setContact($worksheet->getCell([27, $row])->getValue());

                        }
                    }
                    if ($prof == null) {//Il n'y a pas d'user correspondant au professeur : nouveau participant
                        $prof = new User();
                        $prof->setCreatedAt(new \DateTime('now'));
                        //$nomPrenomProf = $worksheet->getCell([26, $row])->getValue();//Adage fournit NOM Prénom, pas le nom et le prénom séparés
                        //Le mail académique est de la form prenom.nom@ac-x.fr
                        $nomPrenomProf = explode('@', $mailprof1)[0];
                        $prof->setEmail($mailprof1);
                        $prof->setUsername($sluger->slug($nomPrenomProf)->toString());
                        $prof->setUai($uai);
                        $prof->setUaiId($etablissement);
                        $prof->setCivilite(explode(' ', $worksheet->getCell([26, $row])->getValue())[0]);
                        $prof->setNom(mb_strtoupper(explode('.', $nomPrenomProf)[1]));
                        $prof->setPrenom(ucfirst(strtolower(explode('.', $nomPrenomProf)[0])));
                        $plainPassword = 'olymphys_' . explode(' ', $nomPrenomProf)[0];//On invite le professeur à changer ce mdp dans le mail d'info de création du compte
                        $password = $passwordHasher->hashPassword($prof, $plainPassword);
                        $prof->setPassword($password);
                        $prof->setRoles(['ROLE_PROF']);
                        $this->doctrine->getManager()->persist($prof);
                        $this->doctrine->getManager()->flush();


                        $mailerUtil->sendCreationCompteProf($prof, $nomPrenomProf, $plainPassword);//on informe le professeur de son inscription sur Olymphys avec ses identifiants
                    }
                    //$nlleEquipe = false;
                    $idAdage = $worksheet->getCell([1, $row])->getValue();//l'id adage évite  de créer  plusieurs fois la même équipe
                    $equipe = $this->doctrine->getRepository(Equipesadmin::class)->findOneBy(['idAdage' => $idAdage]);//L'id d'adage est sensé discriminer les équipes du tableau excel
                    //Attention les équipe créées directement sur olymphys n'ont pas d'id adage
                    if (!$equipe) {//pas d'équipe avec cet idadage, donc il faut créer l'équipe

                        $equipe = new Equipesadmin();
                        $equipe->setIdAdage($idAdage);
                        $numero = [];
                        if (count($listeEquipes) == 0) {//Pour la première équipe qui s'inscrit
                            $num = 1;
                            $equipe->setNumero($num);
                        } else {
                            $i = 0;
                            foreach ($listeEquipes as $equipelist) {
                                $numero[$i] = $equipelist->getNumero();
                                $i = $i + 1;
                            }
                            $maxNumero = max($numero);
                            $num = $maxNumero + 1;
                            $equipe->setNumero($num);
                        }
                        $equipe->setEdition($edition);
                        $equipe->setCreatedAt(new \DateTime($worksheet->getCell([2, $row])->getValue()));
                        $equipe->setLyceeLocalite($etablissement->getCommune());
                        $equipe->setDenominationLycee($etablissement->getDenominationPrincipale());
                        $equipe->setNomLycee($etablissement->getnom());
                        $equipe->setSelectionnee(false);
                        $equipe->setUaiId($etablissement);
                        $equipe->setUai($etablissement->getUai());
                        $equipe->setLyceeAcademie($worksheet->getCell([13, $row])->getValue());
                        $nlleEquipe = true;
                        /*dd($worksheet->getCell([2, $row])->getValue());
                        $createdAt = new \DateTime($worksheet->getCell([2, $row])->getValue());
                        $equipe->setCreatedAt($createdAt);*/

                        //on met à jour les données à partir des données adages : pas bonne idée ça détruit les modifs qu'on fait les profs sur olymphys
                        $titreProjet = $worksheet->getCell([23, $row])->getValue();
                        $equipe->setIdProf1($prof);
                        $nomProf1 = $prof->getNom();
                        $prenomProf1 = $prof->getPrenom();
                        $equipe->setNomProf1($nomProf1);
                        $equipe->setPrenomProf1($prenomProf1);

                        (int)$worksheet->getCell([30, $row])->getValue() > 5 ? $nbEleves = 5 : $nbEleves = (int)$worksheet->getCell([30, $row])->getValue();
                        $partenaires = array_filter([
                            trim((string)$worksheet->getCell([31, $row])->getValue()),
                            trim((string)$worksheet->getCell([32, $row])->getValue()),
                            trim((string)$worksheet->getCell([33, $row])->getValue()),
                        ], static fn(string $value): bool => $value !== '');
                        $partenaire = implode(', ', $partenaires);
                        $equipe->setPartenaire($partenaire);
                        $equipe->setTitreProjet($titreProjet);
                        $equipe->setNbeleves($nbEleves);
                        $equipe->setDescription($worksheet->getCell([36, $row])->getValue());


                        $this->doctrine->getManager()->persist($equipe);
                        $this->doctrine->getManager()->flush();
                        $rempliOdpfEquipesPassees = new OdpfRempliEquipesPassees($this->doctrine);
                        $rempliOdpfEquipesPassees->OdpfRempliEquipePassee($equipe);
                        //createdAt est par défaut fixée à la date de traitement du fichier, et remplace createdAt par la date actuelle
                        //pas trouvé où cette commande est écrite
                        //un deuxième persist et flush est un update et la date d'inscription est bonne
                        //$equipe->setCreatedAt(new \DateTime($worksheet->getCell([2, $row])->getValue()));
                        // $this->doctrine->getManager()->persist($equipe);
                        //$this->doctrine->getManager()->flush();

                        //Les élèves sont importés depuis adage avant l'import des équipes pou'on puisse les affecter à l'équipe

                        //On ajoute les élèves à cette équipe
                        $eleves = null;
                        /*if ($equipe->getIdAdage() != null) {
                            $eleves = $this->doctrine->getRepository(Elevesinter::class)->findBy(['idAdage' => $equipe->getIdAdage()]);
                            if ($eleves) {


                                foreach ($eleves as $eleve) {
                                    $eleve->setEquipe($equipe);
                                    $this->doctrine->getManager()->persist($eleve);
                                    $this->doctrine->getManager()->flush();
                                }
                            }
                        }*/


                        $professeur = $this->doctrine->getRepository(Professeurs::class)->findOneBy(['user' => $prof]);
                        if ($professeur == null) {
                            $professeur = new Professeurs();
                            $professeur->setUser($prof);
                        }
                        $professeur->addEquipe($equipe);
                        $this->doctrine->getManager()->persist($professeur);
                        $this->doctrine->getManager()->flush();
                        if ($nlleEquipe) $mailerUtil->sendConfirmeInscriptionEquipe($equipe, $prof, null, null);//on informe le professeur de l'inscription de son équipe sur Olymphys


                    }
                    if ($equipe) {
                        //vérification équipes passées création si pas encore créée
                        $edition = $equipe->getEdition();
                        $repositoryEquipesPassees = $this->doctrine->getRepository(OdpfEquipesPassees::class);
                        $repositoryEditionsPassees = $this->doctrine->getRepository(OdpfEditionsPassees::class);
                        //$repositoryEleves = $this->doctrine->getRepository(Elevesinter::class);
                        $editionPassee = $repositoryEditionsPassees->findOneBy(['edition' => $edition->getEd()]);
                        //$em = $this->doctrine->getManager();
                        $OdpfEquipepassee = $repositoryEquipesPassees->createQueryBuilder('e')
                            ->where('e.numero =:numero')
                            ->andWhere('e.editionspassees= :edition')
                            ->setParameters(new ArrayCollection([
                                new Parameter('numero', $equipe->getNumero()),
                                new Parameter('edition', $editionPassee)
                            ]))
                            ->getQuery()->getOneOrNullResult();

                        if ($OdpfEquipepassee === null) {
                            $rempliOdpfEquipesPassees = new OdpfRempliEquipesPassees($this->doctrine);
                            $rempliOdpfEquipesPassees->OdpfRempliEquipePassee($equipe);
                        }


                    }


                }
                if (!$mailprof1) {

                    $this->addFlash('warning', 'Le mail du prof 1 de l\'équipe du lycée ' . $worksheet->getCell([9, $row]) . '  est vide, équipe non ajoutée');

                }
            }

            $url = $this->adminUrlGenerator->setDashboard(DashboardController::class)
                ->setController(EquipesadminCrudController::class)
                ->setAction('index')->generateUrl();
            return $this->redirect($url);


        }

        return $this->render('bundles/EasyAdminBundle/extractionAdage.html.twig', array('form' => $form->createView()));


    }
}
