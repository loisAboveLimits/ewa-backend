<?php

use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Extension\CoreExtension;
use Twig\Extension\SandboxExtension;
use Twig\MacroNamespace;
use Twig\Markup;
use Twig\Sandbox\SecurityError;
use Twig\Sandbox\SecurityNotAllowedTagError;
use Twig\Sandbox\SecurityNotAllowedFilterError;
use Twig\Sandbox\SecurityNotAllowedFunctionError;
use Twig\Sandbox\SecurityNotAllowedTestError;
use Twig\Source;
use Twig\Template;
use Twig\TemplateWrapper;

/* core/modules/navigation/templates/navigation-menu.html.twig */
class __TwigTemplate_f48fb508a233e616b798390b9ab09303 extends Template
{
    private Source $source;
    /**
     * @var array<string, MacroNamespace>
     */
    private array $macros = [];
    private int $activeRenders = 0;

    public function __construct(Environment $env)
    {
        $this->sandbox = $env->getExtension(SandboxExtension::class)->getChecker();
        parent::__construct($env);

        $this->source = $this->getSourceContext();

        $this->parent = false;

        $this->blocks = [
        ];
    }

    protected function doDisplay(array $context, array $blocks = []): iterable
    {
        $macros = $this->macros;
        ++$this->activeRenders;
        try {
            // line 1
            $macros["menus"] = $this->macros["menus"] = $this->getMacroNamespace();
            // line 2
            yield "<ul class=\"toolbar-block__list\">
  ";
            // line 3
            yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(($macros["menus"] ?? $this->throwUninitializedMacroNamespace(3))->call("menu_items", [($context["items"] ?? null), ($context["attributes"] ?? null), 0], $context, 3, $this->source));
            yield "
</ul>

";
            $this->env->getExtension('\Drupal\Core\Template\TwigExtension')
                ->checkDeprecations($context, ["_self", "items", "attributes", "menu_level", "v"]);        } finally {
            if (!--$this->activeRenders) {
                $this->macros = [];
            }
        }
        return; yield;
    }

    protected function loadDeclaredMacros(): array
    {
        return [
            "menu_items" => new \Twig\TwigMacro("menu_items", function ($items = null, $attributes = null, $menu_level = null, ...$varargs): string|Markup {
                // line 6
                $macros = $this->macros;
                $context = [
                    "items" => $items,
                    "attributes" => $attributes,
                    "menu_level" => $menu_level,
                    "varargs" => $varargs,
                ] + $this->env->getGlobals();

                $blocks = [];

                return ('' === $tmp = implode('', iterator_to_array((function () use (&$context, $macros, $blocks) {
                    // line 7
                    yield "  ";
                    $context['_parent'] = $context;
                    $context['_seq'] = CoreExtension::ensureTraversable(($context["items"] ?? null));
                    foreach ($context['_seq'] as $context["_key"] => $context["item"]) {
                        // line 8
                        yield "
    ";
                        // line 9
                        $context["item_link_tag"] = "a";
                        // line 10
                        yield "
    ";
                        // line 11
                        if ((($tmp = CoreExtension::getAttribute($this->env, $this->source, CoreExtension::getAttribute($this->env, $this->source, $context["item"], "url", [], "any", false, false, true, 11), "isRouted", [], "any", false, false, true, 11)) && $tmp instanceof Markup ? (string) $tmp : $tmp)) {
                            // line 12
                            yield "      ";
                            if ((CoreExtension::getAttribute($this->env, $this->source, CoreExtension::getAttribute($this->env, $this->source, $context["item"], "url", [], "any", false, false, true, 12), "routeName", [], "any", false, false, true, 12) == "<nolink>")) {
                                // line 13
                                yield "        ";
                                $context["item_link_tag"] = Twig\Extension\CoreExtension::constant("\\Drupal\\Core\\GeneratedNoLink::TAG");
                                // line 14
                                yield "      ";
                            } elseif ((CoreExtension::getAttribute($this->env, $this->source, CoreExtension::getAttribute($this->env, $this->source, $context["item"], "url", [], "any", false, false, true, 14), "routeName", [], "any", false, false, true, 14) == "<button>")) {
                                // line 15
                                yield "        ";
                                $context["item_link_tag"] = Twig\Extension\CoreExtension::constant("\\Drupal\\Core\\GeneratedButton::TAG");
                                // line 16
                                yield "      ";
                            }
                            // line 17
                            yield "    ";
                        }
                        // line 18
                        yield "
    ";
                        // line 19
                        if (Twig\Extension\CoreExtension::testEmpty(CoreExtension::getAttribute($this->env, $this->source, CoreExtension::getAttribute($this->env, $this->source, CoreExtension::getAttribute($this->env, $this->source, $context["item"], "url", [], "any", false, false, true, 19), "options", [], "any", false, false, true, 19), "attributes", [], "any", false, false, true, 19))) {
                            // line 20
                            yield "      ";
                            $context["item_link_attributes"] = $this->extensions['Drupal\Core\Template\TwigExtension']->createAttribute();
                            // line 21
                            yield "    ";
                        } else {
                            // line 22
                            yield "      ";
                            $context["item_link_attributes"] = $this->extensions['Drupal\Core\Template\TwigExtension']->createAttribute(CoreExtension::getAttribute($this->env, $this->source, CoreExtension::getAttribute($this->env, $this->source, CoreExtension::getAttribute($this->env, $this->source, $context["item"], "url", [], "any", false, false, true, 22), "options", [], "any", false, false, true, 22), "attributes", [], "any", false, false, true, 22));
                            // line 23
                            yield "    ";
                        }
                        // line 24
                        yield "
    ";
                        // line 25
                        $context["item_id"] = (("navigation-link--" . (((($tmp = CoreExtension::getAttribute($this->env, $this->source, CoreExtension::getAttribute($this->env, $this->source, $context["item"], "original_link", [], "any", false, false, true, 25), "pluginId", [], "any", false, false, true, 25)) && $tmp instanceof Markup ? (string) $tmp : $tmp)) ? ((\Drupal\Component\Utility\Html::getClass(CoreExtension::getAttribute($this->env, $this->source, CoreExtension::getAttribute($this->env, $this->source, $context["item"], "original_link", [], "any", false, false, true, 25), "pluginId", [], "any", false, false, true, 25)) . "-")) : (""))) . Twig\Extension\CoreExtension::random($this->env->getCharset()));
                        // line 26
                        yield "    ";
                        if ((($context["menu_level"] ?? null) == 0)) {
                            // line 27
                            yield "      ";
                            if (Twig\Extension\CoreExtension::testEmpty(CoreExtension::getAttribute($this->env, $this->source, $context["item"], "below", [], "any", false, false, true, 27))) {
                                // line 28
                                yield "        <li id=\"";
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->escapeFilter($this->env, ($context["item_id"] ?? null), "html", null, true);
                                yield "\" class=\"toolbar-block__list-item\">
          ";
                                // line 29
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(Twig\Extension\CoreExtension::include($this->env, $context, "navigation:toolbar-button", ["attributes" => CoreExtension::getAttribute($this->env, $this->source, CoreExtension::getAttribute($this->env, $this->source, CoreExtension::getAttribute($this->env, $this->source,                                 // line 30
($context["item_link_attributes"] ?? null), "setAttribute", ["href", Twig\Extension\CoreExtension::default($this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(CoreExtension::getAttribute($this->env, $this->source, $context["item"], "url", [], "any", false, false, true, 30)), null)], "method", false, false, true, 30), "setAttribute", ["data-drupal-tooltip", CoreExtension::getAttribute($this->env, $this->source, $context["item"], "title", [], "any", false, false, true, 30)], "method", false, false, true, 30), "setAttribute", ["data-drupal-tooltip-class", "admin-toolbar__tooltip"], "method", false, false, true, 30), "icon" => CoreExtension::getAttribute($this->env, $this->source,                                 // line 31
$context["item"], "icon", [], "any", false, false, true, 31), "html_tag" =>                                 // line 32
($context["item_link_tag"] ?? null), "text" => CoreExtension::getAttribute($this->env, $this->source,                                 // line 33
$context["item"], "title", [], "any", false, false, true, 33), "modifiers" => Twig\Extension\CoreExtension::filter($this->env, $this->env->hasExtension(\Twig\Extension\SandboxExtension::class) && $this->env->getExtension(\Twig\Extension\SandboxExtension::class)->getChecker()->isSandboxed($this->source), ["collapsible", (((                                // line 36
($context["item_link_tag"] ?? null) == "span")) ? ("non-interactive") : (null))],                                 // line 37
function ($__v__) use ($context, $macros) { $context["v"] = $__v__; return  !(null === ($context["v"] ?? null)); })], false));
                                // line 38
                                yield "
        </li>
      ";
                            } else {
                                // line 41
                                yield "        <li id=\"";
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->escapeFilter($this->env, ($context["item_id"] ?? null), "html", null, true);
                                yield "\" class=\"toolbar-block__list-item toolbar-popover\" data-toolbar-popover>
          ";
                                // line 42
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(Twig\Extension\CoreExtension::include($this->env, $context, "navigation:toolbar-button", ["action" => t("Extend"), "attributes" => $this->extensions['Drupal\Core\Template\TwigExtension']->createAttribute(["aria-expanded" => "false", "aria-controls" =>                                 // line 46
($context["item_id"] ?? null), "data-toolbar-popover-control" => true, "data-has-safe-triangle" => true]), "icon" => CoreExtension::getAttribute($this->env, $this->source,                                 // line 50
$context["item"], "icon", [], "any", false, false, true, 50), "text" => CoreExtension::getAttribute($this->env, $this->source,                                 // line 51
$context["item"], "title", [], "any", false, false, true, 51), "modifiers" => ["expand--side", "collapsible"], "extra_classes" => ["toolbar-popover__control"]], false));
                                // line 59
                                yield "
          <div class=\"toolbar-popover__wrapper\" data-toolbar-popover-wrapper inert>
            ";
                                // line 61
                                if ((($tmp = CoreExtension::getAttribute($this->env, $this->source, $context["item"], "url", [], "any", false, false, true, 61)) && $tmp instanceof Markup ? (string) $tmp : $tmp)) {
                                    // line 62
                                    yield "              ";
                                    yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(Twig\Extension\CoreExtension::include($this->env, $context, "navigation:toolbar-button", ["attributes" => CoreExtension::getAttribute($this->env, $this->source,                                     // line 63
($context["item_link_attributes"] ?? null), "setAttribute", ["href", $this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(CoreExtension::getAttribute($this->env, $this->source, $context["item"], "url", [], "any", false, false, true, 63))], "method", false, false, true, 63), "html_tag" =>                                     // line 64
($context["item_link_tag"] ?? null), "text" => CoreExtension::getAttribute($this->env, $this->source,                                     // line 65
$context["item"], "title", [], "any", false, false, true, 65), "modifiers" => ["large", "dark"], "extra_classes" => ["toolbar-popover__header"]], false));
                                    // line 73
                                    yield "
            ";
                                } else {
                                    // line 75
                                    yield "              ";
                                    yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(Twig\Extension\CoreExtension::include($this->env, $context, "navigation:toolbar-button", ["attributes" => $this->extensions['Drupal\Core\Template\TwigExtension']->createAttribute(), "modifiers" => ["large", "dark", "non-interactive"], "extra_classes" => ["toolbar-popover__header"], "html_tag" => "span", "text" => CoreExtension::getAttribute($this->env, $this->source,                                     // line 86
$context["item"], "title", [], "any", false, false, true, 86)], false));
                                    // line 87
                                    yield "
            ";
                                }
                                // line 89
                                yield "            <ul class=\"toolbar-menu toolbar-popover__menu\">
              ";
                                // line 90
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(($macros["menus"] ?? $this->throwUninitializedMacroNamespace(90))->call("menu_items", [CoreExtension::getAttribute($this->env, $this->source, $context["item"], "below", [], "any", false, false, true, 90), ($context["attributes"] ?? null), 1], $context, 90, $this->source));
                                yield "
            </ul>
          </div>
        </li>
      ";
                            }
                            // line 95
                            yield "
    ";
                        } elseif ((                        // line 96
($context["menu_level"] ?? null) == 1)) {
                            // line 97
                            yield "      <li class=\"toolbar-menu__item toolbar-menu__item--level-";
                            yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->escapeFilter($this->env, ($context["menu_level"] ?? null), "html", null, true);
                            yield "\">
        ";
                            // line 98
                            if (Twig\Extension\CoreExtension::testEmpty(CoreExtension::getAttribute($this->env, $this->source, $context["item"], "below", [], "any", false, false, true, 98))) {
                                // line 99
                                yield "          ";
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(Twig\Extension\CoreExtension::include($this->env, $context, "navigation:toolbar-button", ["attributes" => CoreExtension::getAttribute($this->env, $this->source,                                 // line 100
($context["item_link_attributes"] ?? null), "setAttribute", ["href", Twig\Extension\CoreExtension::default($this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(CoreExtension::getAttribute($this->env, $this->source, $context["item"], "url", [], "any", false, false, true, 100)), null)], "method", false, false, true, 100), "text" => CoreExtension::getAttribute($this->env, $this->source,                                 // line 101
$context["item"], "title", [], "any", false, false, true, 101), "html_tag" =>                                 // line 102
($context["item_link_tag"] ?? null), "extra_classes" => [(((                                // line 104
($context["item_link_tag"] ?? null) == "span")) ? ("toolbar-button--non-interactive") : (""))]], false));
                                // line 106
                                yield "
        ";
                            } else {
                                // line 108
                                yield "          ";
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(Twig\Extension\CoreExtension::include($this->env, $context, "navigation:toolbar-button", ["attributes" => $this->extensions['Drupal\Core\Template\TwigExtension']->createAttribute(["aria-expanded" => "false", "data-toolbar-menu-trigger" =>                                 // line 111
($context["menu_level"] ?? null)]), "text" => CoreExtension::getAttribute($this->env, $this->source,                                 // line 113
$context["item"], "title", [], "any", false, false, true, 113), "modifiers" => ["expand--down"]], false));
                                // line 115
                                yield "
          <ul class=\"toolbar-menu toolbar-menu--level-";
                                // line 116
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->escapeFilter($this->env, (($context["menu_level"] ?? null) + 1), "html", null, true);
                                yield "\" inert>
            ";
                                // line 117
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(($macros["menus"] ?? $this->throwUninitializedMacroNamespace(117))->call("menu_items", [CoreExtension::getAttribute($this->env, $this->source, $context["item"], "below", [], "any", false, false, true, 117), ($context["attributes"] ?? null), (($context["menu_level"] ?? null) + 1)], $context, 117, $this->source));
                                yield "
          </ul>
        ";
                            }
                            // line 120
                            yield "      </li>
    ";
                        } else {
                            // line 122
                            yield "      <li class=\"toolbar-menu__item toolbar-menu__item--level-";
                            yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->escapeFilter($this->env, ($context["menu_level"] ?? null), "html", null, true);
                            yield "\">
        ";
                            // line 123
                            if (Twig\Extension\CoreExtension::testEmpty(CoreExtension::getAttribute($this->env, $this->source, $context["item"], "below", [], "any", false, false, true, 123))) {
                                // line 124
                                yield "          ";
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->escapeFilter($this->env, $this->extensions['Drupal\Core\Template\TwigExtension']->getLink(CoreExtension::getAttribute($this->env, $this->source, $context["item"], "title", [], "any", false, false, true, 124), CoreExtension::getAttribute($this->env, $this->source, $context["item"], "url", [], "any", false, false, true, 124), ["class" => ["toolbar-menu__link", ("toolbar-menu__link--" .                                 // line 127
($context["menu_level"] ?? null))], "data-index-text" => Twig\Extension\CoreExtension::lower($this->env->getCharset(), Twig\Extension\CoreExtension::first($this->env->getCharset(), CoreExtension::getAttribute($this->env, $this->source,                                 // line 129
$context["item"], "title", [], "any", false, false, true, 129)))]), "html", null, true);
                                // line 130
                                yield "
        ";
                            } else {
                                // line 132
                                yield "          <button
            class=\"toolbar-menu__link toolbar-menu__link--";
                                // line 133
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->escapeFilter($this->env, ($context["menu_level"] ?? null), "html", null, true);
                                yield "\"
            data-toolbar-menu-trigger=\"";
                                // line 134
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->escapeFilter($this->env, ($context["menu_level"] ?? null), "html", null, true);
                                yield "\"
            aria-expanded=\"false\"
            data-index-text=\"";
                                // line 136
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->escapeFilter($this->env, Twig\Extension\CoreExtension::lower($this->env->getCharset(), Twig\Extension\CoreExtension::first($this->env->getCharset(), CoreExtension::getAttribute($this->env, $this->source, $context["item"], "title", [], "any", false, false, true, 136))), "html", null, true);
                                yield "\"
          >
            <span data-toolbar-action class=\"toolbar-menu__link-action visually-hidden\">";
                                // line 138
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(t("Extend"));
                                yield "</span>
            <span class=\"toolbar-menu__link-title\">";
                                // line 139
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->escapeFilter($this->env, CoreExtension::getAttribute($this->env, $this->source, $context["item"], "title", [], "any", false, false, true, 139), "html", null, true);
                                yield "</span>
            ";
                                // line 140
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->escapeFilter($this->env, $this->extensions['Drupal\Core\Template\IconsTwigExtension']->getIconRenderable("navigation", "chevron", ["class" => "toolbar-menu__chevron", "size" => 16]), "html", null, true);
                                yield "
          </button>
          <ul class=\"toolbar-menu toolbar-menu--level-";
                                // line 142
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->escapeFilter($this->env, (($context["menu_level"] ?? null) + 1), "html", null, true);
                                yield "\" inert>
            ";
                                // line 143
                                yield (string) $this->extensions['Drupal\Core\Template\TwigExtension']->renderVar(($macros["menus"] ?? $this->throwUninitializedMacroNamespace(143))->call("menu_items", [CoreExtension::getAttribute($this->env, $this->source, $context["item"], "below", [], "any", false, false, true, 143), ($context["attributes"] ?? null), (($context["menu_level"] ?? null) + 1)], $context, 143, $this->source));
                                yield "
          </ul>
        ";
                            }
                            // line 146
                            yield "      </li>
    ";
                        }
                        // line 148
                        yield "  ";
                    }
                    $_parent = $context['_parent'];
                    unset($context['_seq'], $context['_key'], $context['item'], $context['_parent']);
                    $context = array_intersect_key($context, $_parent);
                    $context += $_parent;
                    return; yield;
                })(), false))) ? '' : new Markup($tmp, $this->env->getCharset());
            }, ["items" => false, "attributes" => false, "menu_level" => false], false),
        ];
    }

    /**
     * @codeCoverageIgnore
     */
    public function getTemplateName(): string
    {
        return "core/modules/navigation/templates/navigation-menu.html.twig";
    }

    /**
     * @codeCoverageIgnore
     */
    public function isTraitable(): bool
    {
        return false;
    }

    /**
     * @codeCoverageIgnore
     */
    public function getDefaultEscapeStrategy(): string|false
    {
        return "html";
    }

    /**
     * @codeCoverageIgnore
     */
    public function getDebugInfo(): array
    {
        return array (  313 => 148,  309 => 146,  303 => 143,  299 => 142,  294 => 140,  290 => 139,  286 => 138,  281 => 136,  276 => 134,  272 => 133,  269 => 132,  265 => 130,  263 => 129,  262 => 127,  260 => 124,  258 => 123,  253 => 122,  249 => 120,  243 => 117,  239 => 116,  236 => 115,  234 => 113,  233 => 111,  231 => 108,  227 => 106,  225 => 104,  224 => 102,  223 => 101,  222 => 100,  220 => 99,  218 => 98,  213 => 97,  211 => 96,  208 => 95,  200 => 90,  197 => 89,  193 => 87,  191 => 86,  189 => 75,  185 => 73,  183 => 65,  182 => 64,  181 => 63,  179 => 62,  177 => 61,  173 => 59,  171 => 51,  170 => 50,  169 => 46,  168 => 42,  163 => 41,  158 => 38,  156 => 37,  155 => 36,  154 => 33,  153 => 32,  152 => 31,  151 => 30,  150 => 29,  145 => 28,  142 => 27,  139 => 26,  137 => 25,  134 => 24,  131 => 23,  128 => 22,  125 => 21,  122 => 20,  120 => 19,  117 => 18,  114 => 17,  111 => 16,  108 => 15,  105 => 14,  102 => 13,  99 => 12,  97 => 11,  94 => 10,  92 => 9,  89 => 8,  84 => 7,  72 => 6,  53 => 3,  50 => 2,  48 => 1,);
    }

    public function getSourceContext(): Source
    {
        return Source::createWithLazyPath("", "core/modules/navigation/templates/navigation-menu.html.twig", $this->getSourcePath(...));
    }
    
    public function ensureSecurityChecked(): void
    {
        if ($this->sandbox->isSandboxed($this->source)) {
            $this->checkSecurity();
        }
    }
    
    public function checkSecurity()
    {
        static $tags = ["import" => 1, "macro" => 6, "for" => 7, "set" => 9, "if" => 11];
        static $filters = ["clean_class" => 25, "escape" => 28, "default" => 30, "render" => 30, "filter" => 37, "t" => 43, "lower" => 129, "first" => 129];
        static $functions = ["constant" => 13, "create_attribute" => 20, "random" => 25, "include" => 29, "link" => 124, "icon" => 140];
        static $tests = [];

        try {
            $this->sandbox->checkSecurity(
                [0 => "import", 1 => "macro", 2 => "for", 3 => "set", 4 => "if"],
                [0 => "clean_class", 1 => "escape", 2 => "default", 3 => "render", 4 => "filter", 5 => "t", 6 => "lower", 7 => "first"],
                [0 => "constant", 1 => "create_attribute", 2 => "random", 3 => "include", 4 => "link", 5 => "icon"],
                [],
                $this->source
            );
        } catch (SecurityError $e) {
            if ($e instanceof SecurityNotAllowedTagError && isset($tags[$e->getTagName()])) {
                $e->setTemplateLine($tags[$e->getTagName()]);
            } elseif ($e instanceof SecurityNotAllowedFilterError && isset($filters[$e->getFilterName()])) {
                $e->setTemplateLine($filters[$e->getFilterName()]);
            } elseif ($e instanceof SecurityNotAllowedFunctionError && isset($functions[$e->getFunctionName()])) {
                $e->setTemplateLine($functions[$e->getFunctionName()]);
            } elseif ($e instanceof SecurityNotAllowedTestError && isset($tests[$e->getTestName()])) {
                $e->setTemplateLine($tests[$e->getTestName()]);
            }

            throw $e;
        }

    }
}
