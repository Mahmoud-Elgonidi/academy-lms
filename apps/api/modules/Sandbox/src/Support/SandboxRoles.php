<?php

namespace Modules\Sandbox\Support;

/**
 * The sign-ins a visitor gets with a sandbox: one per role the demo has, by
 * the demo's own address (renamed to the sandbox's domain when it is made),
 * each with a password of its own, and the panel it opens (academy: /admin,
 * teach: /teach, family: /my).
 */
final class SandboxRoles
{
    /** role => [demo address before the rename, panel] */
    public const ACCOUNTS = [
        'owner' => ['owner@demo.test', 'academy'],
        'scheduler' => ['scheduler@demo.test', 'academy'],
        'accountant' => ['accountant@demo.test', 'academy'],
        'sales' => ['sales@demo.test', 'academy'],
        'teacher' => ['khaled@demo.test', 'teach'],
        // A mother of two (a child and a middle-schooler), the demo's busiest family.
        'guardian' => ['hala.guardian@demo.test', 'family'],
        // One learner in each stage's look (People's LearnerStage, by age): the most lessons of each.
        'student_kids' => ['fahd@demo.test', 'family'],
        'student_middle' => ['ziad@demo.test', 'family'],
        'student_teen' => ['maryam@demo.test', 'family'],
        'student_adult' => ['reem@demo.test', 'family'],
    ];

    public const PANEL_PATHS = ['academy' => '/admin', 'teach' => '/teach', 'family' => '/my'];

    /** The sandbox's own mail domain (.test: never delivered, never the demo's). */
    public static function domain(string $slug): string
    {
        return $slug.'.sandbox.test';
    }

    public static function email(string $role, string $slug): string
    {
        return str_replace('@demo.test', '@'.self::domain($slug), self::ACCOUNTS[$role][0]);
    }
}
