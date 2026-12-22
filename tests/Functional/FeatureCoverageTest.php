<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Attribute\RequiresFeature;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Walks the router and refuses a route that neither carries App\Attribute\RequiresFeature nor
 * appears in the list of deliberate exemptions below.
 *
 * **This is the only thing that makes the coverage of ~950 routes verifiable at all**
 * (design/validated/feature-access.md §7.1). Without it, "the agenda is switched off" means the menu
 * entry is gone and /agenda/events/new still answers - a feature only the curious reach, which is
 * the first of the twelve things this design forbids. Nobody audits nine hundred routes by hand
 * twice; this does it on every push.
 *
 * A new route therefore fails here until somebody decides which feature it belongs to. That is the
 * intended friction: the decision is cheap when the route is being written and expensive a year
 * later.
 *
 * **An exemption is a decision too**, which is why each one below is grouped under the reason it was
 * granted rather than listed flat. There are exactly six reasons, and a route that fits none of them
 * needs an attribute, not a seventh.
 */
class FeatureCoverageTest extends KernelTestCase
{
    /**
     * The screens the catalogue deliberately leaves out (§1, "Hors périmètre, volontairement"), plus
     * the ones that would lock somebody out if they could be switched off.
     *
     * @return array<string, list<string>> reason => route name prefixes and exact names
     */
    private function exemptions(): array
    {
        return [
            // §1: putting these in the catalogue would add a lock-out risk for nothing. The profile,
            // the theme, the language, the login, the changelog and the technical description are
            // not features an establishment "runs" - they are how somebody uses their own account.
            'outside the catalogue on purpose' => [
                'app_about',
                'app_changelog',
                'app_technical',
                // « Mon avatar » included (app_profile_avatar*, design/validated/quiz-tournament.md
                // §16): sending a photo or drawing an avatar is for every account, never behind the
                // serious games module it was born in.
                'app_profile',
                // The serious games' former avatar address, now a 301 to « Mon avatar »: a bookmark
                // must land there whatever the module says.
                'app_serious_games_avatar',
                'app_locale_switch',
                'app_logout',
                'app_password_renewal',
                'app_home',
                'app_resources',
                // « Installer Formatool » (design/validated/quiz-tournament.md §13): putting the
                // platform on one's home screen is how somebody uses their own account, for every
                // role, and switching it off would only hide the iPhone sign-in advice it carries.
                'app_install',
            ],
            // Reached without being logged in, so there is no account to resolve a feature against:
            // the resolver would answer the catalogue's defaults for an anonymous visitor and could
            // only ever shut the door on somebody trying to get in.
            'public, no account yet' => [
                // The sign-in screen, the magic link, and « Je n'arrive pas à me connecter » -
                // App\Controller\PublicTicketController, which is the support ticket somebody opens
                // precisely because they cannot get in.
                'app_login',
                'api_login',
                'api_magic_login',
                // The mobile apps' refresh and sign-out: the caller's JWT has run out, so there is
                // no account to resolve until the refresh token has been read.
                'api_token_',
                // The three PublicContactEmailController screens, reached from a link in an e-mail
                // and therefore possibly by somebody who is not signed in.
                'app_profile_contact_email_confirm',
                // The deployment banner. Its read route is polled by the login screen, so it is
                // asked by visitors with no account; its write route is called by the deploy
                // workflow, which has no account at all and is authenticated by a shared secret
                // instead (App\Controller\DeploymentNoticeController). Neither is a feature an
                // establishment runs - « la plateforme redémarre » is not switchable, and a
                // catalogue entry could only ever hide the warning from the people who need it.
                'app_deployment_notice_',
                // The retired Campus web app: every old /campus-app/ address answers a 301 to /, for
                // whoever follows it (App\Controller\CampusAppRetiredController) - an old icon or
                // an old mail, quite possibly signed out. Nothing an establishment runs.
                'app_campus_app_retired',
                // « Cours en ligne », the public half (design/validated/cours-en-ligne.md §3): a
                // teacher's public page and the courses on it are read by visitors who hold no
                // account, so the resolver would answer « off » and 404 the very pages the feature
                // exists to publish. What makes them exist is a published course; writing and
                // publishing one is guarded (app_online_courses_*).
                'app_public_courses_',
                // A live contest's public address, /live/{code} (design/validated/quiz-live-public.md):
                // what its QR code opens, for a guest with no account as much as for a signed-in one.
                // App\Controller\QuizLive\PlayController asks the feature itself - for the contest's
                // host, and for the account entering a class contest - and 404s when it is off.
                // /live alone only asks for a code, and finds no contest whose host has it off.
                'app_quiz_live_join',
                'app_quiz_live_entry',
                'app_quiz_live_guest',
                'app_quiz_live_play',
                'app_quiz_live_answer',
                // A public word cloud's address, /cloud/{code} (design/validated/word-cloud-public.md):
                // what its QR code opens, for visitors without an account. App\Controller\WordCloud\
                // PublicController asks the feature itself, for the cloud's author, and 404s when off.
                'app_word_cloud_public_join',
                'app_word_cloud_public',
                'app_word_cloud_public_submit',
                // A feedback's address, /feedback/{code} (design/validated/feedback.md §5), same shape:
                // App\Controller\Feedback\PublicController asks the feature itself, for its author.
                'app_feedback_public',
                // A public wall's address, /wall/{code} (design/validated/collaborative-walls-v2.md
                // §5), and every gesture a visitor may make there: App\Controller\Wall\
                // PublicController asks the feature itself, for the wall's creator, and 404s when off.
                'app_public_wall_',
            ],
            // The mobile app's own account plumbing. Same reason as the row above, one step later:
            // an account that cannot read its profile cannot be told what it may see.
            'the account plumbing the mobile app needs to start at all' => [
                'api_profile_',
            ],
            // The veille's ingestion endpoints. The collecting agent has no account either: it
            // presents one key, checked by hand in App\Service\Jobboard\IngestAuthenticator, and
            // that key is what decides the filière of everything it deposits. The resolver would
            // see an anonymous visitor, fall back on the catalogue (`jobboard` is off by default)
            // and shut the door on the one caller these routes exist for.
            'the collecting agent holds no account' => [
                'api_jobboard_',
            ],
            // e-CO runners have **no account at all** - they authenticate by join token, checked by
            // hand in EcoRunnerApiController. The resolver would see an anonymous visitor, fall back
            // on the catalogue (`eco` is off by default) and 404 every runner in a race.
            'e-CO runners hold no account' => [
                'api_eco_runner_',
            ],
            // The OAuth plumbing of the Claude connector: the discovery documents, dynamic client
            // registration and the token endpoint are called by claude.ai's server, with no account
            // to resolve a feature against. The consent screen is reached before anybody is known -
            // it signs the person in with their service password, never the establishment one - so
            // it asks the feature of the person it has just identified, by hand
            // (App\Controller\OAuth\AuthorizeController). /mcp carries the attribute itself.
            'the Claude connector\'s clients hold no account' => [
                'app_oauth_authorize',
                'app_oauth_protected_resource_metadata',
                'app_oauth_authorization_server_metadata',
                'app_oauth_register',
                'app_oauth_token',
            ],
            // OnlyOffice's own calls (design/validated/collaborative-office-documents.md §4.1): the
            // office server fetches a file and posts its saves with no account, authenticated by an
            // HMAC-signed address and by its JWT. A file it is in must keep saving whatever the
            // matrix says - a feature switched off mid-session would lose the pupils' last minutes.
            // Every screen that hands it a file carries the attribute.
            'the office server holds no account' => [
                'app_office_file',
                'app_office_model',
                'app_office_callback',
            ],
            // The one upload component of the application (App\Form\FilePickerType) is on some
            // fifteen forms across a dozen features. Its staging endpoint belongs to none of them,
            // and switching it off would take every one of those forms with it. What `file_library`
            // removes is the Bibliothèque **tab**, in the type itself - not the ability to attach a
            // file (§8.1).
            'the shared upload component, which belongs to no single feature' => [
                'app_upload_stage',
                'app_upload_discard',
            ],
            // §8.8, and the reason the "admin has everything" rule is not negotiable: no setting may
            // close the screen the settings are made on. This covers Paramètres itself - the
            // structure, the groups, a formation's own membership - which is not a feature but the
            // place features are configured from.
            'administering the platform, including this system itself' => [
                'app_settings_',
                // Gestion > Fonctionnalités - the matrix itself. Admin-only, and deliberately
                // unguarded: no setting made there may close the screen the settings are made on.
                'app_features',
                'app_directory_users_features',
                'app_program_settings',
                'app_program_settings_referent',
                'app_program_settings_student',
                'app_program_settings_teacher',
                'app_program_students',
                'app_program_teachers',
                // The shared access-condition editor, opened from several features' screens
                // (course space, sequences, quiz). Each of those doors is guarded on its own; the
                // sub-editor behind them belongs to no one of them.
                'app_access_condition',
                // « Se connecter en tant que » - App\Controller\ImpersonationController. Not a
                // feature an establishment runs: one administrator uses it to reproduce what
                // somebody is describing, and a catalogue entry could only ever take away the tool
                // used to answer them. Guarded by ROLE_ADMIN on both routes and by
                // App\Security\ImpersonationSubscriber on the switch itself.
                'app_impersonate',
                'app_impersonate_search',
                // Dev-machine only: App\Controller\DevMailInboxController stands in for Mailpit and
                // is not something the establishment runs.
                'dev_mail_inbox',
            ],
        ];
    }

    public function testEveryRouteBelongsToAFeatureOrIsExemptOnPurpose(): void
    {
        self::bootKernel();
        $router = static::getContainer()->get(RouterInterface::class);

        $unmarked = [];

        foreach ($router->getRouteCollection() as $name => $route) {
            $controller = $route->getDefault('_controller');

            // Symfony's own routes (`_profiler`, `_wdt`) are not this application's screens.
            if (!\is_string($controller) || !str_starts_with($controller, 'App\\Controller\\')) {
                continue;
            }

            if ($this->isExempt($name)) {
                continue;
            }

            if (null === $this->featureAttributeFor($controller)) {
                $unmarked[] = sprintf('%s (%s)', $name, $route->getPath());
            }
        }

        sort($unmarked);

        $this->assertSame([], $unmarked, sprintf(
            "%d route(s) belong to no feature and are not exempt.\n\n".
            "Put #[RequiresFeature(Feature::…)] on the controller (or on the action, which wins over\n".
            "its class), or add the route to this test's exemptions() with the reason it is one.\n\n%s",
            \count($unmarked),
            implode("\n", $unmarked),
        ));
    }

    /**
     * The mirror of the rule above: an exemption that no longer matches any route is an exemption
     * nobody removed, and it silently widens with every route named after it.
     */
    public function testEveryExemptionStillMatchesARoute(): void
    {
        self::bootKernel();
        $router = static::getContainer()->get(RouterInterface::class);
        $names = array_keys($router->getRouteCollection()->all());

        $stale = [];
        foreach ($this->exemptions() as $reason => $prefixes) {
            foreach ($prefixes as $prefix) {
                $matches = array_filter($names, static fn (string $name): bool => str_starts_with($name, $prefix));

                if ([] === $matches) {
                    $stale[] = sprintf('%s (%s)', $prefix, $reason);
                }
            }
        }

        $this->assertSame([], $stale, "Exemption(s) matching no route any more:\n".implode("\n", $stale));
    }

    private function isExempt(string $name): bool
    {
        foreach ($this->exemptions() as $prefixes) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The attribute the subscriber would find: the action's if it declares one, otherwise its
     * class's.
     */
    private function featureAttributeFor(string $controller): ?RequiresFeature
    {
        [$class, $method] = array_pad(explode('::', $controller, 2), 2, '__invoke');

        if (!class_exists($class)) {
            return null;
        }

        $reflection = new \ReflectionClass($class);

        if ($reflection->hasMethod($method)) {
            $onMethod = $reflection->getMethod($method)->getAttributes(RequiresFeature::class);

            if ([] !== $onMethod) {
                return $onMethod[0]->newInstance();
            }
        }

        $onClass = $reflection->getAttributes(RequiresFeature::class);

        return [] === $onClass ? null : $onClass[0]->newInstance();
    }
}
