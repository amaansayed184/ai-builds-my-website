import { Head, Link, usePage } from '@inertiajs/react';
import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import {
    ArrowRight,
    BadgeCheck,
    FileSearch,
    MessageSquareWarning,
} from 'lucide-react';
import { useEffect, useRef } from 'react';
import { dashboard, login } from '@/routes';
/* @chisel-registration */
import { register } from '@/routes';
/* @end-chisel-registration */

const headline =
    'A real website for your business, built from facts you can check.';

const steps = [
    {
        title: 'Tell us about the business',
        body: 'A name and a city are enough to start. Add your website, social links, notes, a price list PDF or photos — whatever you already have.',
    },
    {
        title: 'We read, then we check',
        body: 'Files, links and a web search become facts. Each one keeps where it came from. If two sources disagree, you get a question instead of a guess.',
    },
    {
        title: 'Edit, then publish',
        body: 'Rewrite any section yourself or ask for another version. Publish to a public link that reads your confirmed facts every time it loads.',
    },
];

const promises = [
    {
        icon: FileSearch,
        title: 'Every fact has a source',
        body: 'A phone number, a price, an opening hour — each one is stored with the file, link or note it came from, and whether you have confirmed it.',
    },
    {
        icon: MessageSquareWarning,
        title: 'Disagreements become questions',
        body: 'Two different phone numbers never get silently averaged into one. Both are shown side by side and you decide.',
    },
    {
        icon: BadgeCheck,
        title: 'The AI cannot write your details',
        body: 'Contact details and prices are copied from the facts table. A fact guard also deletes any AI sentence containing a number, price or boast that no fact supports.',
    },
];

/**
 * Splits a headline into words so each one can rise into place. The full
 * sentence stays in aria-label, and the spans are decorative, so a screen
 * reader reads one clean heading.
 */
function SplitHeadline() {
    const words = headline.split(' ');

    return (
        <h1
            aria-label={headline}
            className="flex flex-wrap gap-x-[0.26em] gap-y-1 font-serif text-4xl leading-[1.05] tracking-tight sm:text-6xl lg:text-7xl"
        >
            {words.map((word, index) => (
                <span
                    key={`${word}-${index}`}
                    className="inline-block overflow-hidden py-[0.04em]"
                >
                    <span
                        aria-hidden="true"
                        data-hero-word
                        className="inline-block will-change-transform"
                    >
                        {word}
                    </span>
                </span>
            ))}
        </h1>
    );
}

export default function Welcome() {
    const { auth } = usePage().props;
    const page = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const reduced = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        ).matches;

        if (reduced || !page.current) {
            return;
        }

        gsap.registerPlugin(ScrollTrigger);

        const scope = gsap.context(() => {
            gsap.from('[data-hero-word]', {
                yPercent: 110,
                opacity: 0,
                duration: 0.9,
                ease: 'power3.out',
                stagger: 0.045,
            });

            gsap.from('[data-hero-fade]', {
                y: 18,
                opacity: 0,
                duration: 0.7,
                ease: 'power2.out',
                delay: 0.35,
                stagger: 0.12,
            });

            gsap.utils
                .toArray<HTMLElement>('[data-reveal]')
                .forEach((section) => {
                    gsap.from(section.querySelectorAll('[data-reveal-item]'), {
                        y: 24,
                        opacity: 0,
                        duration: 0.7,
                        ease: 'power2.out',
                        stagger: 0.08,
                        scrollTrigger: {
                            trigger: section,
                            start: 'top 85%',
                            once: true,
                        },
                    });
                });
        }, page);

        return () => scope.revert();
    }, []);

    return (
        <>
            <Head title="A website built from facts" />
            <div
                ref={page}
                className="relative min-h-screen overflow-x-hidden bg-background text-foreground"
            >
                {/* Slow moving colour wash. Purely decorative, and frozen for reduced motion. */}
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 overflow-hidden"
                >
                    <div className="absolute -top-40 -left-32 size-[38rem] rounded-full bg-amber-200/50 blur-3xl motion-safe:animate-[drift_22s_ease-in-out_infinite] dark:bg-amber-500/10" />
                    <div className="absolute -top-24 right-0 size-[32rem] rounded-full bg-orange-200/40 blur-3xl motion-safe:animate-[drift_28s_ease-in-out_infinite_reverse] dark:bg-orange-500/10" />
                    <div className="absolute inset-0 bg-[radial-gradient(ellipse_at_top,transparent_35%,var(--background)_78%)]" />
                </div>

                <header className="relative mx-auto flex w-full max-w-6xl items-center justify-between px-5 py-6 sm:px-8">
                    <span className="font-serif text-lg tracking-tight">
                        AI Builds My Website
                    </span>
                    <nav className="flex items-center gap-2 text-sm">
                        {auth.user ? (
                            <Link
                                href={dashboard()}
                                className="rounded-full bg-foreground px-5 py-2 font-medium text-background transition-colors hover:bg-foreground/85 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                            >
                                Dashboard
                            </Link>
                        ) : (
                            <>
                                <Link
                                    href={login()}
                                    className="rounded-full px-4 py-2 text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    Log in
                                </Link>
                                {/* @chisel-registration */}
                                <Link
                                    href={register()}
                                    className="rounded-full bg-foreground px-5 py-2 font-medium text-background transition-colors hover:bg-foreground/85 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                >
                                    Start free
                                </Link>
                                {/* @end-chisel-registration */}
                            </>
                        )}
                    </nav>
                </header>

                <main className="relative mx-auto w-full max-w-6xl px-5 sm:px-8">
                    <section className="pt-10 pb-20 sm:pt-20">
                        <p
                            data-hero-fade
                            className="mb-6 inline-flex items-center gap-2 rounded-full border bg-background/60 px-3 py-1 text-xs text-muted-foreground backdrop-blur"
                        >
                            <span className="size-1.5 rounded-full bg-emerald-500" />
                            Never invents facts
                        </p>

                        <SplitHeadline />

                        <p
                            data-hero-fade
                            className="mt-7 max-w-xl text-base text-muted-foreground sm:text-lg"
                        >
                            Paste your links, notes and price list. We read
                            them, keep track of where every detail came from,
                            and write the site around the facts you confirm.
                        </p>

                        <div
                            data-hero-fade
                            className="mt-9 flex flex-wrap items-center gap-3"
                        >
                            <Link
                                href={auth.user ? dashboard() : register()}
                                className="inline-flex items-center gap-2 rounded-full bg-foreground px-6 py-3 text-sm font-medium text-background transition-colors hover:bg-foreground/85 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                            >
                                Build my website
                                <ArrowRight className="size-4" />
                            </Link>
                            <a
                                href="#how-it-works"
                                className="inline-flex items-center rounded-full border px-6 py-3 text-sm font-medium transition-colors hover:bg-accent/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                            >
                                How it works
                            </a>
                        </div>
                    </section>

                    <section
                        id="how-it-works"
                        data-reveal
                        className="scroll-mt-8 border-t py-20"
                    >
                        <p
                            data-reveal-item
                            className="text-xs tracking-[0.2em] text-muted-foreground uppercase"
                        >
                            Three steps
                        </p>
                        <h2
                            data-reveal-item
                            className="mt-4 max-w-lg font-serif text-3xl tracking-tight sm:text-4xl"
                        >
                            From a messy folder to a page you can share.
                        </h2>

                        <ol className="mt-12 grid gap-10 sm:grid-cols-3">
                            {steps.map((step, index) => (
                                <li
                                    key={step.title}
                                    data-reveal-item
                                    className="border-t pt-5"
                                >
                                    <span className="font-serif text-sm text-muted-foreground">
                                        {String(index + 1).padStart(2, '0')}
                                    </span>
                                    <h3 className="mt-3 text-base font-medium">
                                        {step.title}
                                    </h3>
                                    <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                                        {step.body}
                                    </p>
                                </li>
                            ))}
                        </ol>
                    </section>

                    <section data-reveal className="border-t py-20">
                        <p
                            data-reveal-item
                            className="text-xs tracking-[0.2em] text-muted-foreground uppercase"
                        >
                            The rule behind everything
                        </p>
                        <h2
                            data-reveal-item
                            className="mt-4 max-w-2xl font-serif text-3xl tracking-tight sm:text-4xl"
                        >
                            Your website should not know more about your
                            business than you do.
                        </h2>

                        <div className="mt-12 grid gap-6 sm:grid-cols-3">
                            {promises.map((promise) => (
                                <div
                                    key={promise.title}
                                    data-reveal-item
                                    className="rounded-2xl border bg-card/60 p-6 backdrop-blur"
                                >
                                    <promise.icon className="size-5 text-muted-foreground" />
                                    <h3 className="mt-4 text-base font-medium">
                                        {promise.title}
                                    </h3>
                                    <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                                        {promise.body}
                                    </p>
                                </div>
                            ))}
                        </div>
                    </section>

                    <section data-reveal className="border-t py-20">
                        <div
                            data-reveal-item
                            className="flex flex-col items-start justify-between gap-6 rounded-3xl border bg-card/60 p-8 backdrop-blur sm:flex-row sm:items-center"
                        >
                            <div>
                                <h2 className="font-serif text-2xl tracking-tight sm:text-3xl">
                                    Try it with the sample price list.
                                </h2>
                                <p className="mt-2 max-w-md text-sm text-muted-foreground">
                                    A fictional bakery, so nothing real is
                                    touched. Upload it during intake and watch
                                    the pipeline run end to end.
                                </p>
                            </div>
                            <Link
                                href={auth.user ? dashboard() : register()}
                                className="inline-flex shrink-0 items-center gap-2 rounded-full bg-foreground px-6 py-3 text-sm font-medium text-background transition-colors hover:bg-foreground/85 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                            >
                                Start
                                <ArrowRight className="size-4" />
                            </Link>
                        </div>
                    </section>
                </main>

                <footer className="relative mx-auto flex w-full max-w-6xl flex-col gap-2 border-t px-5 py-10 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between sm:px-8">
                    <span>AI Builds My Website · internship project</span>
                    <span>Laravel · Inertia · React · Gemini</span>
                </footer>
            </div>
        </>
    );
}
