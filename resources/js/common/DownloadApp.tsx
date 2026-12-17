// resources/js/pages/DownloadApp.tsx
import React, { useState } from "react";
import { useNavigate } from "react-router-dom";
import { Button } from "../components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from "../components/ui/dialog";
import { QRCodeSVG } from "qrcode.react";
import {
    ArrowLeft,
    BarChart3,
    Bell,
    CheckCircle,
    Download,
    Fingerprint,
    ScanFace,
    Shield,
    Smartphone,
    Vote,
    Zap,
} from "lucide-react";

// Inline GitHub mark (newer lucide-react versions no longer ship brand icons)
const GithubIcon: React.FC<{ className?: string }> = ({ className }) => (
    <svg
        viewBox="0 0 24 24"
        fill="currentColor"
        className={className}
        aria-hidden="true"
    >
        <path d="M12 .5C5.65.5.5 5.65.5 12c0 5.08 3.29 9.39 7.86 10.91.58.1.79-.25.79-.56v-2c-3.2.7-3.87-1.37-3.87-1.37-.52-1.33-1.28-1.69-1.28-1.69-1.04-.71.08-.7.08-.7 1.15.08 1.76 1.18 1.76 1.18 1.03 1.76 2.69 1.25 3.35.96.1-.74.4-1.25.73-1.54-2.55-.29-5.24-1.28-5.24-5.69 0-1.26.45-2.28 1.18-3.09-.12-.29-.51-1.46.11-3.05 0 0 .97-.31 3.17 1.18a11 11 0 0 1 5.78 0c2.2-1.49 3.17-1.18 3.17-1.18.62 1.59.23 2.76.11 3.05.74.81 1.18 1.83 1.18 3.09 0 4.42-2.69 5.39-5.25 5.68.41.36.78 1.06.78 2.14v3.17c0 .31.21.67.8.56A11.51 11.51 0 0 0 23.5 12C23.5 5.65 18.35.5 12 .5Z" />
    </svg>
);

// ⚠️ Replace with your real GitHub repository / release links for OccElection.
const GITHUB_REPO = "https://github.com/McAi82/electionMobile/releases/download";
const ANDROID_URL = `${GITHUB_REPO}/versions/OccElection.apk`;
const IOS_URL = `${GITHUB_REPO}`;

type Platform = "android" | "ios";

const downloads: Record<Platform, { label: string; url: string }> = {
    android: { label: "Android", url: ANDROID_URL },
    ios: { label: "iOS", url: IOS_URL },
};

const features = [
    {
        icon: Vote,
        title: "Vote from anywhere",
        description: "Cast your ballot on campus or at home while the election is open.",
    },
    {
        icon: Fingerprint,
        title: "Face recognition login",
        description: "A quick face scan confirms that only you can vote with your account.",
    },
    {
        icon: BarChart3,
        title: "Live results",
        description: "Watch the count update as votes come in.",
    },
    {
        icon: Bell,
        title: "Election notifications",
        description: "Get alerts for announcements and when results are posted.",
    },
    {
        icon: Shield,
        title: "Private ballot",
        description: "Your vote is encrypted and can't be traced back to you.",
    },
    {
        icon: Zap,
        title: "Built for phones",
        description: "Light and quick, even on an older device.",
    },
];

const requirements = [
    {
        platform: "Android",
        items: ["Android 8.0 or higher", "Front camera for face recognition", "50 MB free storage"],
    },
    {
        platform: "iOS",
        items: ["iOS 13.0 or higher", "Face ID or camera access", "50 MB free storage"],
    },
];

const steps = [
    {
        title: "Download the app",
        body: "Tap the button for your phone. It opens the OccElection page on GitHub.",
    },
    {
        title: "Allow the install",
        body: "On Android, allow installs from unknown sources if your phone asks.",
    },
    {
        title: "Sign in",
        body: "Open OccElection and log in with your student account.",
    },
    {
        title: "Register your face",
        body: "Follow the on-screen scan once. You'll use it every time you vote.",
    },
];

const PhoneMockup: React.FC = () => (
    <div className="relative mx-auto w-[260px] shrink-0" aria-hidden="true">
        <div className="absolute -inset-6 rounded-[3rem] bg-blue-600/10 blur-2xl" />
        <div className="relative rounded-[2.75rem] bg-slate-900 p-3 shadow-2xl">
            <div className="mx-auto mb-2 h-1.5 w-16 rounded-full bg-slate-700" />
            <div className="overflow-hidden rounded-[2.1rem] bg-white">
                <div className="bg-blue-600 px-5 pb-5 pt-6 text-white">
                    <p className="text-xs text-blue-100">OccElection</p>
                    <p className="text-lg font-semibold leading-tight">Confirm it's you</p>
                </div>

                <div className="flex flex-col items-center px-5 pb-5 pt-6">
                    <div className="relative flex h-36 w-36 items-center justify-center rounded-full border-4 border-blue-600">
                        <div className="absolute inset-2 rounded-full border-2 border-dashed border-blue-300" />
                        <ScanFace className="h-16 w-16 text-blue-600" strokeWidth={1.5} />
                        <div className="occ-scan absolute left-3 right-3 h-0.5 rounded-full bg-blue-500/80" />
                    </div>
                    <p className="mt-3 text-sm font-medium text-slate-800">Hold still</p>
                    <p className="text-xs text-slate-500">Scanning your face…</p>

                    <div className="mt-5 w-full space-y-2">
                        {["Vote", "Abstain"].map((p, i) => (
                            <div
                                key={p}
                                className="flex items-center justify-between rounded-xl border border-slate-200 px-3 py-2"
                            >
                                <span className="text-xs font-medium text-slate-700">{p}</span>
                                <span
                                    className={`h-3 w-3 rounded-full border-2 ${
                                        i === 0
                                            ? "border-blue-600 bg-blue-600"
                                            : "border-slate-300"
                                    }`}
                                />
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </div>
    </div>
);

const DownloadApp: React.FC = () => {
    const navigate = useNavigate();
    const [modalOpen, setModalOpen] = useState(false);
    const [platform, setPlatform] = useState<Platform>("android");
    const active = downloads[platform];

    const openDownload = (p: Platform): void => {
        setPlatform(p);
        setModalOpen(true);
    };

    return (
        <div className="min-h-screen bg-white">
            <div className="mx-auto max-w-5xl px-4 py-6 sm:px-6">
                <Button
                    variant="ghost"
                    onClick={() => navigate(-1)}
                    className="-ml-3 text-slate-600 hover:text-slate-900"
                >
                    <ArrowLeft className="mr-2 h-4 w-4" />
                    Back
                </Button>
            </div>

            {/* Hero */}
            <section className="bg-blue-50">
                <div className="mx-auto grid max-w-5xl items-center gap-12 px-4 py-14 sm:px-6 lg:grid-cols-[1fr_auto] lg:gap-20 lg:py-20">
                    <div>
                        <h1 className="max-w-xl text-4xl font-bold leading-[1.1] tracking-tight text-slate-900 sm:text-5xl">
                            Vote in OCC elections from your phone
                        </h1>
                        <p className="mt-5 max-w-lg text-lg leading-relaxed text-slate-600">
                            OccElection is the official student election app. Sign in, confirm
                            it's you with a face scan, and cast your ballot in minutes.
                        </p>

                        <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                            <button
                                type="button"
                                onClick={() => openDownload("android")}
                                className="inline-flex items-center justify-center gap-3 rounded-xl bg-blue-600 px-6 py-4 text-base font-semibold text-white shadow-lg shadow-blue-600/20 transition-colors hover:bg-blue-700 focus:outline-none focus-visible:ring-4 focus-visible:ring-blue-300"
                            >
                                <Download className="h-5 w-5" />
                                Download for Android
                            </button>
                            <button
                                type="button"
                                disabled
                                onClick={() => openDownload("ios")}
                                className="inline-flex items-center justify-center gap-3 rounded-xl bg-slate-900 px-6 py-4 text-base font-semibold text-white transition-colors hover:bg-slate-800 focus:outline-none focus-visible:ring-4 focus-visible:ring-slate-400"
                            >
                                <Download className="h-5 w-5" />
                                IOS Not Available
                            </button>
                        </div>

                        <p className="mt-4 flex items-center gap-2 text-sm text-slate-500">
                            <GithubIcon className="h-4 w-4" />
                            Both downloads are hosted on GitHub.
                        </p>
                    </div>

                    <PhoneMockup />
                </div>
            </section>

            {/* Features */}
            <section className="mx-auto max-w-5xl px-4 py-16 sm:px-6">
                <h2 className="text-2xl font-bold tracking-tight text-slate-900">
                    What you can do in the app
                </h2>
                <div className="mt-8 grid gap-x-12 md:grid-cols-2">
                    {features.map(({ icon: Icon, title, description }) => (
                        <div
                            key={title}
                            className="flex gap-4 border-t border-slate-200 py-5"
                        >
                            <Icon className="mt-0.5 h-5 w-5 shrink-0 text-blue-600" />
                            <div>
                                <h3 className="font-semibold text-slate-900">{title}</h3>
                                <p className="mt-1 text-sm leading-relaxed text-slate-600">
                                    {description}
                                </p>
                            </div>
                        </div>
                    ))}
                </div>
            </section>

            {/* Install + requirements */}
            <section className="border-t border-slate-200 bg-slate-50">
                <div className="mx-auto grid max-w-5xl gap-14 px-4 py-16 sm:px-6 lg:grid-cols-2">
                    <div>
                        <h2 className="text-2xl font-bold tracking-tight text-slate-900">
                            Install in four steps
                        </h2>
                        <ol className="mt-8 space-y-6">
                            {steps.map((step, i) => (
                                <li key={step.title} className="flex gap-4">
                                    <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-600 text-sm font-bold text-white">
                                        {i + 1}
                                    </span>
                                    <div>
                                        <p className="font-semibold text-slate-900">
                                            {step.title}
                                        </p>
                                        <p className="mt-0.5 text-sm leading-relaxed text-slate-600">
                                            {step.body}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ol>
                    </div>

                    <div>
                        <h2 className="text-2xl font-bold tracking-tight text-slate-900">
                            What your phone needs
                        </h2>
                        <div className="mt-8 space-y-8">
                            {requirements.map(({ platform, items }) => (
                                <div key={platform}>
                                    <h3 className="flex items-center gap-2 font-semibold text-slate-900">
                                        <Smartphone className="h-4 w-4 text-blue-600" />
                                        {platform}
                                    </h3>
                                    <ul className="mt-3 space-y-2">
                                        {items.map((item) => (
                                            <li
                                                key={item}
                                                className="flex items-center gap-2 text-sm text-slate-600"
                                            >
                                                <CheckCircle className="h-4 w-4 shrink-0 text-green-600" />
                                                {item}
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </section>

            <Dialog open={modalOpen} onOpenChange={setModalOpen}>
                <DialogContent className="overflow-hidden rounded-2xl p-0 sm:max-w-sm">
                    <div className="bg-blue-600 px-6 py-6 text-center">
                        <div className="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-white/20">
                            <Smartphone className="h-6 w-6 text-white" />
                        </div>
                        <DialogTitle className="text-xl font-bold text-white">
                            OccElection for {active.label}
                        </DialogTitle>
                        <DialogDescription className="mt-1 text-sm text-blue-100">
                            Scan the code with your phone, or download it here.
                        </DialogDescription>
                    </div>

                    <div className="p-6">
                        {/* A phone can't scan its own screen, so the QR code is for larger screens */}
                        <div className="hidden flex-col items-center sm:flex">
                            <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                                <QRCodeSVG
                                    value={active.url}
                                    size={176}
                                    level="M"
                                    marginSize={0}
                                    title={`QR code to download OccElection for ${active.label}`}
                                />
                            </div>
                            <p className="mt-3 text-center text-xs text-slate-500">
                                Open your phone's camera and point it at the code.
                            </p>

                            <div className="my-5 flex w-full items-center gap-3 text-xs text-slate-400">
                                <span className="h-px flex-1 bg-slate-200" />
                                or
                                <span className="h-px flex-1 bg-slate-200" />
                            </div>
                        </div>

                        <a
                            href={active.url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="flex w-full items-center justify-center gap-2 rounded-xl bg-blue-600 px-6 py-4 font-semibold text-white transition-colors hover:bg-blue-700 focus:outline-none focus-visible:ring-4 focus-visible:ring-blue-300"
                        >
                            <Download className="h-5 w-5" />
                            Download directly
                        </a>
                        <p className="mt-3 flex items-center justify-center gap-2 text-xs text-slate-500">
                            <GithubIcon className="h-3.5 w-3.5" />
                            Opens the OccElection page on GitHub
                        </p>
                    </div>
                </DialogContent>
            </Dialog>

            <style>{`
                @keyframes occScan {
                    0%, 100% { top: 22%; }
                    50% { top: 74%; }
                }
                .occ-scan { animation: occScan 2.8s ease-in-out infinite; }
                @media (prefers-reduced-motion: reduce) {
                    .occ-scan { animation: none; top: 50%; }
                }
            `}</style>
        </div>
    );
};

export default DownloadApp;
