import type { Theme } from '@/theme';
import type { Auth } from '@/types/auth';
import type { Badges } from '@/types/badges';
import type { CallsConfig } from '@/types/calls';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        readonly VITE_REVERB_APP_KEY?: string;
        readonly VITE_REVERB_HOST?: string;
        readonly VITE_REVERB_PORT?: string;
        readonly VITE_REVERB_SCHEME?: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            /** Live counts come from useBadges() in @/realtime/badges. */
            badges: Badges;
            locale: string;
            timezone: string;
            availableLocales: Record<string, string>;
            theme: Theme;
            vapidPublicKey: string | null;
            fcmConfigured: boolean;
            androidApp: { downloadUrl: string; latestReleaseApi: string };
            /** Where to open the WebSocket; null without Reverb. */
            reverb: {
                key: string;
                host: string | null;
                port: number;
                scheme: string;
            } | null;
            /** Video calls: on or off, and the STUN servers for the browser. */
            calls: CallsConfig;
            /** The server's clock, for relative times during hydration. */
            now: string;
            impersonating: boolean;
            /** The test phase; a notice dismissed in an earlier one shows again. */
            testPhase: string;
            alphaNoticeDismissed: boolean;
            /** Public events are open to everyone for now (config/events.php). */
            publicEventsOpenToAll: boolean;
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
