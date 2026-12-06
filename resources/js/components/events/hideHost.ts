import { router } from '@inertiajs/vue3';
import { EyeOff } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import { toast, toastError } from '@/lib/toast';
import { update as updateTagPreferences } from '@/routes/contacts/tag-preferences';
import {
    destroy as unmuteOrganizer,
    store as muteOrganizer,
} from '@/routes/organizers/mute';

/** Whose events to hide or show again: an organizer, or a person. */
export type HiddenHost =
    | { kind: 'organizer'; id: number; name: string }
    | { kind: 'person'; id: number; name: string };

/**
 * Hides a host's events from both event lists, or shows them again, with
 * a toast that can undo it. A person is hidden wholly (all their events,
 * as the profile's mute dialog does); showing them again clears every
 * mute of their events, some kinds included, but not their flyers. An
 * organizer has one switch. `reload` names the page props to refresh.
 */
export function useHideHost(reload: string[]) {
    const { t } = useI18n();

    function send(host: HiddenHost, hide: boolean, onDone?: () => void): void {
        const options = {
            preserveScroll: true,
            preserveState: true,
            only: reload,
            onSuccess: () => onDone?.(),
            onError: () => toastError(t('settings.saveFailed')),
        };

        if (host.kind === 'person') {
            router.put(
                updateTagPreferences(host.id).url,
                hide ? { mute_all: true } : { mute_all: false, tag_ids: [] },
                options,
            );
        } else if (hide) {
            router.put(muteOrganizer(host.id).url, {}, options);
        } else {
            router.delete(unmuteOrganizer(host.id).url, options);
        }
    }

    /**
     * `undoable` false leaves Undo out: showing again a person hidden for
     * some kinds only could not be undone by hiding them wholly.
     */
    function setHidden(
        host: HiddenHost,
        hide: boolean,
        undoable: boolean = true,
    ): void {
        send(host, hide, () =>
            toast({
                title: hide
                    ? t('events.hideHost.hidden', { name: host.name })
                    : t('events.hideHost.shown', { name: host.name }),
                description: hide ? t('events.hideHost.hiddenBody') : undefined,
                icon: hide ? EyeOff : undefined,
                action: undoable
                    ? {
                          label: t('ui.undo'),
                          onClick: () => send(host, !hide),
                      }
                    : undefined,
            }),
        );
    }

    return { setHidden };
}
