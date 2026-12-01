<script setup>
    import { Head, Link, router } from '@inertiajs/vue3';
    import { t } from '@/utils/i18n';
    import { ref, computed, onMounted, nextTick } from 'vue';
    import Pagination from '@/Components/Basic/Pagination.vue';
    import axios from 'axios';

    const props = defineProps({
        recordNotificationsPage: Object,
        systemNotificationsPage: Object,
        activeTab: {
            type: String,
            default: 'records'
        },
        recordFilter: {
            type: String,
            default: 'all'
        },
        recordCounts: {
            type: Object,
            default: () => ({ unread_all: 0, unread_beaten: 0, unread_worldrecords: 0, total: 0 })
        },
        systemUnreadCount: {
            type: Number,
            default: 0
        }
    });

    // Highlight support - when navigating from header notification click
    const highlightId = ref(null);

    onMounted(() => {
        const params = new URLSearchParams(window.location.search);
        const id = params.get('highlight');
        if (id) {
            highlightId.value = parseInt(id);
            // Auto-scroll to the highlighted notification
            nextTick(() => {
                const el = document.getElementById('notification-' + id);
                if (el) {
                    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
            // Clear highlight after a few seconds
            setTimeout(() => { highlightId.value = null; }, 4000);
        }
    });

    const activeSystemTab = ref('all');
    const activeRecordTab = ref(props.recordFilter);

    const timeDiff = (time, bettertime) => {
        return Math.abs(bettertime - time);
    };

    const totalCount = computed(() => {
        return (props.recordCounts?.unread_all || 0) + (props.systemUnreadCount || 0);
    });

    const setRecordTab = (tab) => {
        if (activeRecordTab.value === tab) return;
        activeRecordTab.value = tab;
        const url = props.activeTab === 'system'
            ? route('notifications.system.index')
            : route('notifications.index');
        router.get(url, { record_filter: tab }, {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    };

    const refreshCounts = () => {
        router.reload({
            preserveScroll: true,
            preserveState: true,
            only: ['recordCounts', 'systemUnreadCount'],
        });
    };

    const toggleNotificationRead = (notificationId) => {
        axios.post(route('notifications.toggle', notificationId)).then((response) => {
            const notification = props.recordNotificationsPage.data.find(n => n.id === notificationId);
            if (notification) {
                notification.read = response.data.read;
            }
            refreshCounts();
        });
    };

    const markAllAsRead = () => {
        axios.post(route('notifications.clear')).then(() => {
            props.recordNotificationsPage.data.forEach(n => n.read = true);
            refreshCounts();
        });
    };

    const markAllAsUnread = () => {
        axios.post(route('notifications.mark.unread')).then(() => {
            props.recordNotificationsPage.data.forEach(n => n.read = false);
            refreshCounts();
        });
    };

    // System notifications functions
    const toggleSystemNotificationRead = (notificationId) => {
        axios.post(route('notifications.system.toggle', notificationId)).then((response) => {
            const notification = props.systemNotificationsPage.data.find(n => n.id === notificationId);
            if (notification) {
                notification.read = response.data.read;
            }
            refreshCounts();
        });
    };

    // The whole row opens what the notification is about and marks it read on
    // the way out. Reading one is the same gesture as acting on it, and the
    // headline alone was a two-word target; the toggle keeps its own button so
    // a row can still be flipped back without opening anything.
    const markSystemRead = (notification) => {
        if (!notification.read) {
            toggleSystemNotificationRead(notification.id);
        }
    };

    const openSystemNotification = (notification) => {
        markSystemRead(notification);

        if (!notification.url) {
            return;
        }

        // render_completed points at YouTube, everything else at one of our
        // own pages.
        if (/^https?:\/\//i.test(notification.url)) {
            window.open(notification.url, '_blank', 'noopener');
        } else {
            router.visit(notification.url);
        }
    };

    const markAllSystemAsRead = () => {
        axios.post(route('notifications.system.clear')).then(() => {
            props.systemNotificationsPage.data.forEach(n => n.read = true);
            refreshCounts();
        });
    };

    const markAllSystemAsUnread = () => {
        axios.post(route('notifications.system.mark.unread')).then(() => {
            props.systemNotificationsPage.data.forEach(n => n.read = false);
            refreshCounts();
        });
    };

    // Server filters & paginates already; just render what came back.
    const filteredRecordNotifications = computed(() => props.recordNotificationsPage?.data || []);

    // Per-tab unread counts come from the server (full user inbox, not just page).
    const recordTabCounts = computed(() => ({
        all: props.recordCounts?.unread_all || 0,
        beaten: props.recordCounts?.unread_beaten || 0,
        worldrecords: props.recordCounts?.unread_worldrecords || 0,
    }));

    // Filter system notifications by sub-tab category
    const filteredSystemNotifications = computed(() => {
        const notifications = props.systemNotificationsPage?.data || [];

        if (activeSystemTab.value === 'all') {
            return notifications;
        } else if (activeSystemTab.value === 'announcements') {
            return notifications.filter(n => n.type === 'announcement');
        } else if (activeSystemTab.value === 'clan') {
            return notifications.filter(n => ['clan_invite', 'clan_kick', 'clan_accept', 'clan_leave', 'clan_transfer', 'clan_request', 'clan_request_accept', 'clan_request_reject'].includes(n.type));
        } else if (activeSystemTab.value === 'tournament') {
            return notifications.filter(n => ['tournament_start', 'round_start', 'round_end'].includes(n.type));
        } else if (activeSystemTab.value === 'profile') {
            return notifications.filter(n => n.type === 'alias_suggestion');
        } else if (activeSystemTab.value === 'render') {
            return notifications.filter(n => n.type === 'render_completed');
        } else if (activeSystemTab.value === 'maps') {
            return notifications.filter(n => n.type === 'new_map');
        }

        return notifications;
    });

    // Count notifications for each sub-tab (only unread)
    const systemTabCounts = computed(() => {
        const notifications = (props.systemNotificationsPage?.data || []).filter(n => !n.read);
        return {
            all: notifications.length,
            announcements: notifications.filter(n => n.type === 'announcement').length,
            clan: notifications.filter(n => ['clan_invite', 'clan_kick', 'clan_accept', 'clan_leave', 'clan_transfer', 'clan_request', 'clan_request_accept', 'clan_request_reject'].includes(n.type)).length,
            tournament: notifications.filter(n => ['tournament_start', 'round_start', 'round_end'].includes(n.type)).length,
            profile: notifications.filter(n => n.type === 'alias_suggestion').length,
            render: notifications.filter(n => n.type === 'render_completed').length,
            maps: notifications.filter(n => n.type === 'new_map').length,
        };
    });

    // Inline label prefix shown before before/headline/after in the
    // Notification Center. Mirrors the categorization used in the
    // header bell pill so users see "Clan:", "Tournament:" etc.
    const getNotificationPrefix = (type) => {
        if (!type) return null;
        if (type.startsWith('clan_')) return t('Clan:');
        if (type.startsWith('tournament_') || type.startsWith('round_')) return t('Tournament:');
        if (type === 'alias_suggestion') return t('Alias:');
        if (type === 'marketplace') return t('Marketplace:');
        return null;
    };

    // Get icon and color for notification type
    const getNotificationTypeInfo = (type) => {
        const types = {
            'announcement': {
                label: 'Announcements',
                icon: 'M10.34 15.84c-.688-.06-1.386-.09-2.09-.09H7.5a4.5 4.5 0 1 1 0-9h.75c.704 0 1.402-.03 2.09-.09m0 9.18c.253.962.584 1.892.985 2.783.247.55.06 1.21-.463 1.511l-.657.38c-.551.318-1.26.117-1.527-.461a20.845 20.845 0 0 1-1.44-4.282m3.102.069a18.03 18.03 0 0 1-.59-4.59c0-1.586.205-3.124.59-4.59m0 9.18a23.848 23.848 0 0 1 8.835 2.535M10.34 6.66a23.847 23.847 0 0 0 8.835-2.535m0 0A23.74 23.74 0 0 0 18.795 3m.38 1.125a23.91 23.91 0 0 1 1.014 5.395m-1.014 8.855c-.118.38-.245.754-.38 1.125m.38-1.125a23.91 23.91 0 0 0 1.014-5.395m0-3.46c.495.413.811 1.035.811 1.73 0 .695-.316 1.317-.811 1.73m0-3.46a24.347 24.347 0 0 1 0 3.46',
                bgColor: 'bg-blue-500/20',
                borderColor: 'border-blue-500/30',
                iconColor: 'text-blue-400'
            },
            'clan_invite': {
                label: 'Clan Invitations',
                icon: 'M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z',
                bgColor: 'bg-green-500/20',
                borderColor: 'border-green-500/30',
                iconColor: 'text-green-400'
            },
            'clan_kick': {
                label: 'Clan Kicks',
                icon: 'M22 10.5h-6m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM4 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 10.374 21c-2.331 0-4.512-.645-6.374-1.766Z',
                bgColor: 'bg-red-500/20',
                borderColor: 'border-red-500/30',
                iconColor: 'text-red-400'
            },
            'clan_accept': {
                label: 'Clan Acceptances',
                icon: 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
                bgColor: 'bg-purple-500/20',
                borderColor: 'border-purple-500/30',
                iconColor: 'text-purple-400'
            },
            'clan_leave': {
                label: 'Clan Leaves',
                icon: 'M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15M12 9l-3 3m0 0 3 3m-3-3h12.75',
                bgColor: 'bg-orange-500/20',
                borderColor: 'border-orange-500/30',
                iconColor: 'text-orange-400'
            },
            'clan_transfer': {
                label: 'Clan Transfers',
                icon: 'M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5',
                bgColor: 'bg-yellow-500/20',
                borderColor: 'border-yellow-500/30',
                iconColor: 'text-yellow-400'
            },
            'clan_request': {
                label: 'Clan Join Requests',
                icon: 'M19 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM4 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 10.374 21c-2.331 0-4.512-.645-6.374-1.766Z',
                bgColor: 'bg-teal-500/20',
                borderColor: 'border-teal-500/30',
                iconColor: 'text-teal-400'
            },
            'clan_request_accept': {
                label: 'Clan Request Accepted',
                icon: 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
                bgColor: 'bg-green-500/20',
                borderColor: 'border-green-500/30',
                iconColor: 'text-green-400'
            },
            'clan_request_reject': {
                label: 'Clan Request Declined',
                icon: 'M9.75 9.75l4.5 4.5m0-4.5l-4.5 4.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
                bgColor: 'bg-red-500/20',
                borderColor: 'border-red-500/30',
                iconColor: 'text-red-400'
            },
            'tournament_start': {
                label: 'Tournament Starts',
                icon: 'M16.5 18.75h-9m9 0a3 3 0 0 1 3 3h-15a3 3 0 0 1 3-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 0 1-.982-3.172M9.497 14.25a7.454 7.454 0 0 0 .981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 0 0 7.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 0 0 2.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 0 1 2.916.52 6.003 6.003 0 0 1-5.395 4.972m0 0a6.726 6.726 0 0 1-2.749 1.35m0 0a6.772 6.772 0 0 1-3.044 0',
                bgColor: 'bg-pink-500/20',
                borderColor: 'border-pink-500/30',
                iconColor: 'text-pink-400'
            },
            'round_start': {
                label: 'Round Starts',
                icon: 'M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 0 1 0 1.972l-11.54 6.347a1.125 1.125 0 0 1-1.667-.986V5.653Z',
                bgColor: 'bg-cyan-500/20',
                borderColor: 'border-cyan-500/30',
                iconColor: 'text-cyan-400'
            },
            'round_end': {
                label: 'Round Ends',
                icon: 'M5.25 7.5A2.25 2.25 0 0 1 7.5 5.25h9a2.25 2.25 0 0 1 2.25 2.25v9a2.25 2.25 0 0 1-2.25 2.25h-9a2.25 2.25 0 0 1-2.25-2.25v-9Z',
                bgColor: 'bg-indigo-500/20',
                borderColor: 'border-indigo-500/30',
                iconColor: 'text-indigo-400'
            },
            'alias_suggestion': {
                label: 'Alias Suggestions',
                icon: 'M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z',
                bgColor: 'bg-indigo-500/20',
                borderColor: 'border-indigo-500/30',
                iconColor: 'text-indigo-400'
            },
            'new_map': {
                label: 'New Maps',
                icon: 'M9 6.75V15m6-6v8.25m.503 3.498 4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 0 0-1.006 0L3.622 5.689C3.24 5.88 3 6.27 3 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0Z',
                bgColor: 'bg-amber-500/20',
                borderColor: 'border-amber-500/30',
                iconColor: 'text-amber-400'
            },
            'prize_won': {
                label: 'Prizes',
                icon: 'M16.5 18.75h-9m9 0a3 3 0 0 1 3 3h-15a3 3 0 0 1 3-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 0 1-.982-3.172M9.497 14.25a7.454 7.454 0 0 0 .981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 0 0 7.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 0 0 2.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 0 1 2.916.52 6.003 6.003 0 0 1-5.395 4.972m0 0a6.726 6.726 0 0 1-2.749 1.35m0 0a6.772 6.772 0 0 1-3.044 0',
                bgColor: 'bg-yellow-500/20',
                borderColor: 'border-yellow-500/30',
                iconColor: 'text-yellow-400'
            },
            'comps_report_reply': {
                label: 'Comps',
                icon: 'M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 0 1-2.555-.337A5.972 5.972 0 0 1 5.41 20.97a5.969 5.969 0 0 1-.474-.065 4.48 4.48 0 0 0 .978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25Z',
                bgColor: 'bg-blue-500/20',
                borderColor: 'border-blue-500/30',
                iconColor: 'text-blue-400'
            },
            'wish_done': {
                label: 'Wishlist',
                icon: 'M11.48 3.499a.562.562 0 0 1 1.04 0l2.125 5.111a.563.563 0 0 0 .475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 0 0-.182.557l1.285 5.385a.562.562 0 0 1-.84.61l-4.725-2.885a.562.562 0 0 0-.586 0L6.982 20.54a.562.562 0 0 1-.84-.61l1.285-5.386a.562.562 0 0 0-.182-.557l-4.204-3.602a.562.562 0 0 1 .321-.988l5.518-.442a.563.563 0 0 0 .475-.345L11.48 3.5Z',
                bgColor: 'bg-fuchsia-500/20',
                borderColor: 'border-fuchsia-500/30',
                iconColor: 'text-fuchsia-400'
            },
            // Both halves of a wish thread wear the wishlist's star. Purple
            // rather than the fuchsia of "done", because these are a question
            // waiting on somebody rather than an outcome.
            'wish_answer': {
                label: 'Wishlist',
                icon: 'M11.48 3.499a.562.562 0 0 1 1.04 0l2.125 5.111a.563.563 0 0 0 .475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 0 0-.182.557l1.285 5.385a.562.562 0 0 1-.84.61l-4.725-2.885a.562.562 0 0 0-.586 0L6.982 20.54a.562.562 0 0 1-.84-.61l1.285-5.386a.562.562 0 0 0-.182-.557l-4.204-3.602a.562.562 0 0 1 .321-.988l5.518-.442a.563.563 0 0 0 .475-.345L11.48 3.5Z',
                bgColor: 'bg-purple-500/20',
                borderColor: 'border-purple-500/30',
                iconColor: 'text-purple-400'
            },
            'wish_reply': {
                label: 'Wishlist',
                icon: 'M11.48 3.499a.562.562 0 0 1 1.04 0l2.125 5.111a.563.563 0 0 0 .475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 0 0-.182.557l1.285 5.385a.562.562 0 0 1-.84.61l-4.725-2.885a.562.562 0 0 0-.586 0L6.982 20.54a.562.562 0 0 1-.84-.61l1.285-5.386a.562.562 0 0 0-.182-.557l-4.204-3.602a.562.562 0 0 1 .321-.988l5.518-.442a.563.563 0 0 0 .475-.345L11.48 3.5Z',
                bgColor: 'bg-purple-500/20',
                borderColor: 'border-purple-500/30',
                iconColor: 'text-purple-400'
            },
            'marketplace': {
                label: 'Marketplace',
                icon: 'M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.401 2.999 2.999 0 0 0 4.5 0 2.999 2.999 0 0 0 4.5 0 3.001 3.001 0 0 0 3.75.401m-16.5 0a3.001 3.001 0 0 1-.75-3.751L4.5 3h15l1.5 2.598a3.001 3.001 0 0 1-.75 3.751',
                bgColor: 'bg-blue-500/20',
                borderColor: 'border-blue-500/30',
                iconColor: 'text-blue-400'
            },
            'render_completed': {
                label: 'Render Done',
                icon: 'm15.75 10.5 4.72-4.72a.75.75 0 0 1 1.28.53v11.38a.75.75 0 0 1-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25h-9A2.25 2.25 0 0 0 2.25 7.5v9a2.25 2.25 0 0 0 2.25 2.25Z',
                bgColor: 'bg-emerald-500/20',
                borderColor: 'border-emerald-500/30',
                iconColor: 'text-emerald-400'
            }
        };

        return types[type] || {
            label: 'Other Notifications',
            icon: 'M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0',
            bgColor: 'bg-gray-500/20',
            borderColor: 'border-gray-500/30',
            iconColor: 'text-gray-400'
        };
    };
</script>

<template>
    <div class="">
        <Head :title="$t('Notification Center')" />

        <!-- Header Section -->
        <div class="relative bg-gradient-to-b from-black/25 via-black/10 to-transparent pt-6 pb-16">
            <div class="max-w-8xl mx-auto px-4 md:px-6 lg:px-8">
                <div class="flex justify-between items-start flex-wrap gap-4">
                    <div>
                        <h1 class="text-2xl md:text-3xl font-black text-gray-300/90 mb-2">{{ $t('Notification Center') }}</h1>
                        <div class="flex items-center gap-2 text-gray-400">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
                            </svg>
                            <span class="text-sm font-semibold">{{ $tc(':count total notification|:count total notifications', totalCount) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Content Section -->
        <div class="max-w-8xl mx-auto px-4 md:px-6 lg:px-8 -mt-8">
            <div class="bg-black/40 backdrop-blur-sm rounded-xl overflow-hidden shadow-2xl border border-white/5">

                <!-- Modern Tab Navigation -->
                <div class="flex border-b border-white/10">
                    <Link
                        :href="route('notifications.index')"
                        class="flex-1 px-4 py-2 text-center text-sm font-semibold transition-all relative group"
                        :class="activeTab === 'records'
                            ? 'text-orange-400 bg-orange-500/10'
                            : 'text-gray-400 hover:text-white hover:bg-white/5'"
                    >
                        <div class="flex items-center justify-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 12c0-1.232-.046-2.453-.138-3.662a4.006 4.006 0 0 0-3.7-3.7 48.678 48.678 0 0 0-7.324 0 4.006 4.006 0 0 0-3.7 3.7c-.017.22-.032.441-.046.662M19.5 12l3-3m-3 3-3-3m-12 3c0 1.232.046 2.453.138 3.662a4.006 4.006 0 0 0 3.7 3.7 48.656 48.656 0 0 0 7.324 0 4.006 4.006 0 0 0 3.7-3.7c.017-.22.032-.441.046-.662M4.5 12l3 3m-3-3-3 3" />
                            </svg>
                            <span>{{ $t('Record Notifications') }}</span>
                            <span v-if="(recordNotificationsPage?.data || []).filter(n => !n.read).length" class="px-2 py-0.5 rounded-full text-xs font-bold"
                                  :class="activeTab === 'records' ? 'bg-orange-500/30 text-orange-300' : 'bg-white/10 text-gray-400'">
                                {{ (recordNotificationsPage?.data || []).filter(n => !n.read).length }}
                            </span>
                        </div>
                        <div v-if="activeTab === 'records'" class="absolute bottom-0 left-0 right-0 h-0.5 bg-gradient-to-r from-transparent via-orange-400 to-transparent"></div>
                    </Link>

                    <Link
                        :href="route('notifications.system.index')"
                        class="flex-1 px-4 py-2 text-center text-sm font-semibold transition-all relative group"
                        :class="activeTab === 'system'
                            ? 'text-blue-400 bg-blue-500/10'
                            : 'text-gray-400 hover:text-white hover:bg-white/5'"
                    >
                        <div class="flex items-center justify-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.34 15.84c-.688-.06-1.386-.09-2.09-.09H7.5a4.5 4.5 0 1 1 0-9h.75c.704 0 1.402-.03 2.09-.09m0 9.18c.253.962.584 1.892.985 2.783.247.55.06 1.21-.463 1.511l-.657.38c-.551.318-1.26.117-1.527-.461a20.845 20.845 0 0 1-1.44-4.282m3.102.069a18.03 18.03 0 0 1-.59-4.59c0-1.586.205-3.124.59-4.59m0 9.18a23.848 23.848 0 0 1 8.835 2.535M10.34 6.66a23.847 23.847 0 0 0 8.835-2.535m0 0A23.74 23.74 0 0 0 18.795 3m.38 1.125a23.91 23.91 0 0 1 1.014 5.395m-1.014 8.855c-.118.38-.245.754-.38 1.125m.38-1.125a23.91 23.91 0 0 0 1.014-5.395m0-3.46c.495.413.811 1.035.811 1.73 0 .695-.316 1.317-.811 1.73m0-3.46a24.347 24.347 0 0 1 0 3.46" />
                            </svg>
                            <span>{{ $t('System Notifications') }}</span>
                            <span v-if="(systemNotificationsPage?.data || []).filter(n => !n.read).length" class="px-2 py-0.5 rounded-full text-xs font-bold"
                                  :class="activeTab === 'system' ? 'bg-blue-500/30 text-blue-300' : 'bg-white/10 text-gray-400'">
                                {{ (systemNotificationsPage?.data || []).filter(n => !n.read).length }}
                            </span>
                        </div>
                        <div v-if="activeTab === 'system'" class="absolute bottom-0 left-0 right-0 h-0.5 bg-gradient-to-r from-transparent via-blue-400 to-transparent"></div>
                    </Link>
                </div>

                <!-- Record Notifications Content -->
                <div v-if="activeTab === 'records'">
                    <!-- Sub-tabs -->
                    <div class="flex border-b border-white/10 bg-black/20">
                        <button
                            @click="setRecordTab('all')"
                            class="flex-1 px-4 py-2 text-center text-sm font-semibold transition-all relative group"
                            :class="activeRecordTab === 'all'
                                ? 'text-orange-400 bg-orange-500/10'
                                : 'text-gray-400 hover:text-white hover:bg-white/5'"
                        >
                            <div class="flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 0 1 0 3.75H5.625a1.875 1.875 0 0 1 0-3.75Z" />
                                </svg>
                                <span>{{ $t('All Records') }}</span>
                                <span v-if="recordTabCounts.all" class="px-2 py-0.5 rounded-full text-xs font-bold"
                                      :class="activeRecordTab === 'all' ? 'bg-orange-500/30 text-orange-300' : 'bg-white/10 text-gray-400'">
                                    {{ recordTabCounts.all }}
                                </span>
                            </div>
                            <div v-if="activeRecordTab === 'all'" class="absolute bottom-0 left-0 right-0 h-0.5 bg-gradient-to-r from-transparent via-orange-400 to-transparent"></div>
                        </button>

                        <button
                            @click="setRecordTab('beaten')"
                            class="flex-1 px-4 py-2 text-center text-sm font-semibold transition-all relative group"
                            :class="activeRecordTab === 'beaten'
                                ? 'text-blue-400 bg-blue-500/10'
                                : 'text-gray-400 hover:text-white hover:bg-white/5'"
                        >
                            <div class="flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 12c0-1.232-.046-2.453-.138-3.662a4.006 4.006 0 0 0-3.7-3.7 48.678 48.678 0 0 0-7.324 0 4.006 4.006 0 0 0-3.7 3.7c-.017.22-.032.441-.046.662M19.5 12l3-3m-3 3-3-3m-12 3c0 1.232.046 2.453.138 3.662a4.006 4.006 0 0 0 3.7 3.7 48.656 48.656 0 0 0 7.324 0 4.006 4.006 0 0 0 3.7-3.7c.017-.22.032-.441.046-.662M4.5 12l3 3m-3-3-3 3" />
                                </svg>
                                <span>{{ $t('Beaten Records') }}</span>
                                <span v-if="recordTabCounts.beaten" class="px-2 py-0.5 rounded-full text-xs font-bold"
                                      :class="activeRecordTab === 'beaten' ? 'bg-blue-500/30 text-blue-300' : 'bg-white/10 text-gray-400'">
                                    {{ recordTabCounts.beaten }}
                                </span>
                            </div>
                            <div v-if="activeRecordTab === 'beaten'" class="absolute bottom-0 left-0 right-0 h-0.5 bg-gradient-to-r from-transparent via-blue-400 to-transparent"></div>
                        </button>

                        <button
                            @click="setRecordTab('worldrecords')"
                            class="flex-1 px-4 py-2 text-center text-sm font-semibold transition-all relative group"
                            :class="activeRecordTab === 'worldrecords'
                                ? 'text-yellow-400 bg-yellow-500/10'
                                : 'text-gray-400 hover:text-white hover:bg-white/5'"
                        >
                            <div class="flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 0 1 3 3h-15a3 3 0 0 1 3-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 0 1-.982-3.172M9.497 14.25a7.454 7.454 0 0 0 .981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 0 0 7.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 0 0 2.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 0 1 2.916.52 6.003 6.003 0 0 1-5.395 4.972m0 0a6.726 6.726 0 0 1-2.749 1.35m0 0a6.772 6.772 0 0 1-3.044 0" />
                                </svg>
                                <span>{{ $t('Beaten World Records') }}</span>
                                <span v-if="recordTabCounts.worldrecords" class="px-2 py-0.5 rounded-full text-xs font-bold"
                                      :class="activeRecordTab === 'worldrecords' ? 'bg-yellow-500/30 text-yellow-300' : 'bg-white/10 text-gray-400'">
                                    {{ recordTabCounts.worldrecords }}
                                </span>
                            </div>
                            <div v-if="activeRecordTab === 'worldrecords'" class="absolute bottom-0 left-0 right-0 h-0.5 bg-gradient-to-r from-transparent via-yellow-400 to-transparent"></div>
                        </button>
                    </div>

                    <!-- Bulk Actions -->
                    <div class="flex items-center justify-end gap-2 px-3 py-1.5 bg-black/20 border-b border-white/10">
                        <button @click="markAllAsRead" class="px-2.5 py-1 rounded-lg bg-green-500/20 hover:bg-green-500/30 border border-green-500/30 text-green-400 font-semibold text-xs transition-all flex items-center gap-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                            </svg>
                            {{ $t('Mark All as Read') }}
                        </button>
                        <button @click="markAllAsUnread" class="px-2.5 py-1 rounded-lg bg-yellow-500/20 hover:bg-yellow-500/30 border border-yellow-500/30 text-yellow-400 font-semibold text-xs transition-all flex items-center gap-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.143 17.082a24.248 24.248 0 0 0 3.844.148m-3.844-.148a23.856 23.856 0 0 1-5.455-1.31 8.964 8.964 0 0 0 2.3-5.542m3.155 6.852a3 3 0 0 0 5.667 1.97m1.965-2.277L21 21m-4.225-4.225a23.81 23.81 0 0 0 3.536-1.003A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6.53 6.53m10.245 10.245L6.53 6.53M3 3l3.53 3.53" />
                            </svg>
                            {{ $t('Mark All as Unread') }}
                        </button>
                    </div>

                    <!-- Filtered Notifications -->
                    <div class="divide-y divide-white/5">
                        <div v-for="notification in filteredRecordNotifications" :key="notification.id" :id="'notification-' + notification.id" @click="toggleNotificationRead(notification.id)" class="group px-2 py-1 hover:bg-white/10 hover:!opacity-100 transition-all cursor-pointer" :class="{'opacity-40': notification.read && highlightId !== notification.id, 'ring-2 ring-orange-500/50 bg-orange-500/10 rounded-lg': highlightId === notification.id}">
                            <div class="flex items-center gap-2">
                                <!-- Icon -->
                                <div class="shrink-0">
                                    <div class="w-6 h-6 rounded bg-orange-500/20 border border-orange-500/30 flex items-center justify-center">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3 h-3 text-orange-400">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 12c0-1.232-.046-2.453-.138-3.662a4.006 4.006 0 0 0-3.7-3.7 48.678 48.678 0 0 0-7.324 0 4.006 4.006 0 0 0-3.7 3.7c-.017.22-.032.441-.046.662M19.5 12l3-3m-3 3-3-3m-12 3c0 1.232.046 2.453.138 3.662a4.006 4.006 0 0 0 3.7 3.7 48.656 48.656 0 0 0 7.324 0 4.006 4.006 0 0 0 3.7-3.7c.017-.22.032-.441.046-.662M4.5 12l3 3m-3-3-3 3" />
                                        </svg>
                                    </div>
                                </div>

                                <!-- Content - Single Line -->
                                <div class="flex-1 min-w-0 text-sm text-gray-300 flex items-center gap-2 flex-wrap">
                                    <img onerror="this.src='/images/flags/_404.png'" :src="`/images/flags/${notification.country}.png`" class="w-5 h-4 rounded-sm shadow-sm shrink-0">
                                    <Link :href="`/profile/mdd/${notification.mdd_id}`" class="font-bold text-white hover:text-blue-300 hover:underline transition-colors" v-html="q3tohtml(notification.name)" @click.stop></Link>
                                    <span class="text-xs px-2 py-0.5 rounded-full font-bold uppercase shrink-0" :class="{'bg-purple-500/30 text-purple-300': notification.physics.includes('cpm'), 'bg-blue-500/30 text-blue-300': !notification.physics.includes('cpm')}">
                                        {{ notification.physics }}
                                    </span>
                                    <span class="text-gray-500">{{ $t('broke your time on') }}</span>
                                    <Link class="text-blue-400 hover:text-blue-300 font-semibold hover:underline transition-colors" :href="`/maps/${encodeURIComponent(notification.mapname)}`" @click.stop>{{ notification.mapname }}</Link>
                                    <span class="text-gray-500">{{ $t('with') }}</span>
                                    <span class="font-bold text-white">{{ formatTime(notification.time) }}</span>
                                    <span class="text-green-400 font-semibold">(+{{ formatTime(timeDiff(notification.my_time, notification.time)) }})</span>
                                </div>

                                <!-- Read/Unread Toggle -->
                                <button @click.stop="toggleNotificationRead(notification.id)" class="shrink-0 p-1 rounded hover:bg-white/5 transition-all" :title="notification.read ? $t('Mark as unread') : $t('Mark as read')">
                                    <!-- A sealed envelope is unread and asks to be opened; an opened one
                                         is read. The old check mark read as "approve" and the crossed-out
                                         bell as "mute", neither of which is what this button does. -->
                                    <svg v-if="!notification.read" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 text-blue-400">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" />
                                    </svg>
                                    <svg v-else xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 text-gray-500">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 9v.906a2.25 2.25 0 0 1-1.183 1.981l-6.478 3.488M2.25 9v.906a2.25 2.25 0 0 0 1.183 1.981l6.478 3.488m8.839 2.51-4.66-2.51m0 0-1.023-.55a2.25 2.25 0 0 0-2.134 0l-1.022.55m0 0-4.661 2.51m16.5 1.615a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V8.844a2.25 2.25 0 0 1 1.183-1.981l7.5-4.039a2.25 2.25 0 0 1 2.134 0l7.5 4.039a2.25 2.25 0 0 1 1.183 1.98V19.5Z" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Pagination -->
                    <div class="flex justify-center p-4 border-t border-white/5" v-if="recordNotificationsPage?.total > recordNotificationsPage?.per_page && filteredRecordNotifications.length >= recordNotificationsPage?.per_page">
                        <Pagination :current_page="recordNotificationsPage?.current_page" :last_page="recordNotificationsPage?.last_page" :link="recordNotificationsPage?.first_page_url" pageName="records_page" :only="['recordNotificationsPage']" />
                    </div>

                    <!-- Empty State -->
                    <div v-if="filteredRecordNotifications.length === 0" class="p-12 text-center">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-16 h-16 mx-auto text-gray-600 mb-4">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                        </svg>
                        <h3 class="text-xl font-bold text-gray-400 mb-2">{{ $t('No notifications') }}</h3>
                        <p class="text-gray-500">{{ $t('No notifications in this category.') }}</p>
                    </div>
                </div>

                <!-- System Notifications Content -->
                <div v-if="activeTab === 'system'">
                    <!-- Sub-tabs -->
                    <div class="flex border-b border-white/10 bg-black/20">
                        <button
                            @click="activeSystemTab = 'all'"
                            class="flex-1 px-4 py-2 text-center text-sm font-semibold transition-all relative group"
                            :class="activeSystemTab === 'all'
                                ? 'text-white bg-white/10'
                                : 'text-gray-400 hover:text-white hover:bg-white/5'"
                        >
                            <div class="flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 0 1 0 3.75H5.625a1.875 1.875 0 0 1 0-3.75Z" />
                                </svg>
                                <span>{{ $t('All') }}</span>
                                <span v-if="systemTabCounts.all" class="px-2 py-0.5 rounded-full text-xs font-bold"
                                      :class="activeSystemTab === 'all' ? 'bg-white/30 text-white' : 'bg-white/10 text-gray-400'">
                                    {{ systemTabCounts.all }}
                                </span>
                            </div>
                            <div v-if="activeSystemTab === 'all'" class="absolute bottom-0 left-0 right-0 h-0.5 bg-gradient-to-r from-transparent via-white to-transparent"></div>
                        </button>

                        <button
                            @click="activeSystemTab = 'announcements'"
                            class="flex-1 px-4 py-2 text-center text-sm font-semibold transition-all relative group"
                            :class="activeSystemTab === 'announcements'
                                ? 'text-blue-400 bg-blue-500/10'
                                : 'text-gray-400 hover:text-white hover:bg-white/5'"
                        >
                            <div class="flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.34 15.84c-.688-.06-1.386-.09-2.09-.09H7.5a4.5 4.5 0 1 1 0-9h.75c.704 0 1.402-.03 2.09-.09m0 9.18c.253.962.584 1.892.985 2.783.247.55.06 1.21-.463 1.511l-.657.38c-.551.318-1.26.117-1.527-.461a20.845 20.845 0 0 1-1.44-4.282m3.102.069a18.03 18.03 0 0 1-.59-4.59c0-1.586.205-3.124.59-4.59m0 9.18a23.848 23.848 0 0 1 8.835 2.535M10.34 6.66a23.847 23.847 0 0 0 8.835-2.535m0 0A23.74 23.74 0 0 0 18.795 3m.38 1.125a23.91 23.91 0 0 1 1.014 5.395m-1.014 8.855c-.118.38-.245.754-.38 1.125m.38-1.125a23.91 23.91 0 0 0 1.014-5.395m0-3.46c.495.413.811 1.035.811 1.73 0 .695-.316 1.317-.811 1.73m0-3.46a24.347 24.347 0 0 1 0 3.46" />
                                </svg>
                                <span>{{ $t('Announcements') }}</span>
                                <span v-if="systemTabCounts.announcements" class="px-2 py-0.5 rounded-full text-xs font-bold"
                                      :class="activeSystemTab === 'announcements' ? 'bg-blue-500/30 text-blue-300' : 'bg-white/10 text-gray-400'">
                                    {{ systemTabCounts.announcements }}
                                </span>
                            </div>
                            <div v-if="activeSystemTab === 'announcements'" class="absolute bottom-0 left-0 right-0 h-0.5 bg-gradient-to-r from-transparent via-blue-400 to-transparent"></div>
                        </button>

                        <button
                            @click="activeSystemTab = 'maps'"
                            class="flex-1 px-4 py-2 text-center text-sm font-semibold transition-all relative group"
                            :class="activeSystemTab === 'maps'
                                ? 'text-amber-400 bg-amber-500/10'
                                : 'text-gray-400 hover:text-white hover:bg-white/5'"
                        >
                            <div class="flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 6.75V15m6-6v8.25m.503 3.498 4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 0 0-1.006 0L3.622 5.689C3.24 5.88 3 6.27 3 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0Z" />
                                </svg>
                                <span>{{ $t('Maps') }}</span>
                                <span v-if="systemTabCounts.maps" class="px-2 py-0.5 rounded-full text-xs font-bold"
                                      :class="activeSystemTab === 'maps' ? 'bg-amber-500/30 text-amber-300' : 'bg-white/10 text-gray-400'">
                                    {{ systemTabCounts.maps }}
                                </span>
                            </div>
                            <div v-if="activeSystemTab === 'maps'" class="absolute bottom-0 left-0 right-0 h-0.5 bg-gradient-to-r from-transparent via-amber-400 to-transparent"></div>
                        </button>

                        <button
                            @click="activeSystemTab = 'clan'"
                            class="flex-1 px-4 py-2 text-center text-sm font-semibold transition-all relative group"
                            :class="activeSystemTab === 'clan'
                                ? 'text-green-400 bg-green-500/10'
                                : 'text-gray-400 hover:text-white hover:bg-white/5'"
                        >
                            <div class="flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" />
                                </svg>
                                <span>{{ $t('Clan') }}</span>
                                <span v-if="systemTabCounts.clan" class="px-2 py-0.5 rounded-full text-xs font-bold"
                                      :class="activeSystemTab === 'clan' ? 'bg-green-500/30 text-green-300' : 'bg-white/10 text-gray-400'">
                                    {{ systemTabCounts.clan }}
                                </span>
                            </div>
                            <div v-if="activeSystemTab === 'clan'" class="absolute bottom-0 left-0 right-0 h-0.5 bg-gradient-to-r from-transparent via-green-400 to-transparent"></div>
                        </button>

                        <button
                            @click="activeSystemTab = 'tournament'"
                            class="flex-1 px-4 py-2 text-center text-sm font-semibold transition-all relative group"
                            :class="activeSystemTab === 'tournament'
                                ? 'text-pink-400 bg-pink-500/10'
                                : 'text-gray-400 hover:text-white hover:bg-white/5'"
                        >
                            <div class="flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 0 1 3 3h-15a3 3 0 0 1 3-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 0 1-.982-3.172M9.497 14.25a7.454 7.454 0 0 0 .981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 0 0 7.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 0 0 2.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 0 1 2.916.52 6.003 6.003 0 0 1-5.395 4.972m0 0a6.726 6.726 0 0 1-2.749 1.35m0 0a6.772 6.772 0 0 1-3.044 0" />
                                </svg>
                                <span>{{ $t('Tournament') }}</span>
                                <span v-if="systemTabCounts.tournament" class="px-2 py-0.5 rounded-full text-xs font-bold"
                                      :class="activeSystemTab === 'tournament' ? 'bg-pink-500/30 text-pink-300' : 'bg-white/10 text-gray-400'">
                                    {{ systemTabCounts.tournament }}
                                </span>
                            </div>
                            <div v-if="activeSystemTab === 'tournament'" class="absolute bottom-0 left-0 right-0 h-0.5 bg-gradient-to-r from-transparent via-pink-400 to-transparent"></div>
                        </button>

                        <button
                            @click="activeSystemTab = 'profile'"
                            class="flex-1 px-4 py-2 text-center text-sm font-semibold transition-all relative group"
                            :class="activeSystemTab === 'profile'
                                ? 'text-indigo-400 bg-indigo-500/10'
                                : 'text-gray-400 hover:text-white hover:bg-white/5'"
                        >
                            <div class="flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                </svg>
                                <span>{{ $t('Profile') }}</span>
                                <span v-if="systemTabCounts.profile" class="px-2 py-0.5 rounded-full text-xs font-bold"
                                      :class="activeSystemTab === 'profile' ? 'bg-indigo-500/30 text-indigo-300' : 'bg-white/10 text-gray-400'">
                                    {{ systemTabCounts.profile }}
                                </span>
                            </div>
                            <div v-if="activeSystemTab === 'profile'" class="absolute bottom-0 left-0 right-0 h-0.5 bg-gradient-to-r from-transparent via-indigo-400 to-transparent"></div>
                        </button>

                        <button
                            @click="activeSystemTab = 'render'"
                            class="flex-1 px-4 py-2 text-center text-sm font-semibold transition-all relative group"
                            :class="activeSystemTab === 'render'
                                ? 'text-emerald-400 bg-emerald-500/10'
                                : 'text-gray-400 hover:text-white hover:bg-white/5'"
                        >
                            <div class="flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m15.75 10.5 4.72-4.72a.75.75 0 0 1 1.28.53v11.38a.75.75 0 0 1-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25h-9A2.25 2.25 0 0 0 2.25 7.5v9a2.25 2.25 0 0 0 2.25 2.25Z" />
                                </svg>
                                <span>{{ $t('Render') }}</span>
                                <span v-if="systemTabCounts.render" class="px-2 py-0.5 rounded-full text-xs font-bold"
                                      :class="activeSystemTab === 'render' ? 'bg-emerald-500/30 text-emerald-300' : 'bg-white/10 text-gray-400'">
                                    {{ systemTabCounts.render }}
                                </span>
                            </div>
                            <div v-if="activeSystemTab === 'render'" class="absolute bottom-0 left-0 right-0 h-0.5 bg-gradient-to-r from-transparent via-emerald-400 to-transparent"></div>
                        </button>
                    </div>

                    <!-- Bulk Actions -->
                    <div class="flex items-center justify-end gap-2 px-3 py-1.5 bg-black/20 border-b border-white/10">
                        <button @click="markAllSystemAsRead" class="px-2.5 py-1 rounded-lg bg-green-500/20 hover:bg-green-500/30 border border-green-500/30 text-green-400 font-semibold text-xs transition-all flex items-center gap-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                            </svg>
                            {{ $t('Mark All as Read') }}
                        </button>
                        <button @click="markAllSystemAsUnread" class="px-2.5 py-1 rounded-lg bg-yellow-500/20 hover:bg-yellow-500/30 border border-yellow-500/30 text-yellow-400 font-semibold text-xs transition-all flex items-center gap-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.143 17.082a24.248 24.248 0 0 0 3.844.148m-3.844-.148a23.856 23.856 0 0 1-5.455-1.31 8.964 8.964 0 0 0 2.3-5.542m3.155 6.852a3 3 0 0 0 5.667 1.97m1.965-2.277L21 21m-4.225-4.225a23.81 23.81 0 0 0 3.536-1.003A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6.53 6.53m10.245 10.245L6.53 6.53M3 3l3.53 3.53" />
                            </svg>
                            {{ $t('Mark All as Unread') }}
                        </button>
                    </div>

                    <!-- Filtered Notifications -->
                    <div class="divide-y divide-white/5">
                        <div v-for="notification in filteredSystemNotifications" :key="notification.id" :id="'notification-' + notification.id" @click="openSystemNotification(notification)" class="group px-2 py-1 hover:bg-white/10 hover:!opacity-100 transition-all cursor-pointer" :class="{'opacity-40': notification.read && highlightId !== notification.id, 'ring-2 ring-blue-500/50 bg-blue-500/10 rounded-lg': highlightId === notification.id}">
                            <div class="flex items-center gap-2">
                                <!-- Icon -->
                                <div class="shrink-0">
                                    <div :class="[getNotificationTypeInfo(notification.type).bgColor, getNotificationTypeInfo(notification.type).borderColor, 'w-6 h-6 rounded border flex items-center justify-center']">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" :class="['w-3 h-3', getNotificationTypeInfo(notification.type).iconColor]">
                                            <path stroke-linecap="round" stroke-linejoin="round" :d="getNotificationTypeInfo(notification.type).icon" />
                                        </svg>
                                    </div>
                                </div>

                                <!-- Content -->
                                <div class="flex-1 min-w-0 text-sm text-gray-300">
                                    <template v-if="notification.type === 'announcement'">
                                        <span class="text-gray-400">{{ $t('Announcement:') }}</span>
                                        <span class="ml-1.5 text-blue-400 group-hover:text-blue-300 group-hover:underline font-bold transition-colors" v-html="q3tohtml(notification.headline_localized)"></span>
                                    </template>
                                    <template v-else-if="notification.type === 'render_completed'">
                                        <span class="text-gray-400">{{ $t('Render:') }}</span>
                                        <Link v-if="notification.subheadline" @click.stop="markSystemRead(notification)" class="ml-1.5 inline-flex items-center gap-1 align-middle text-emerald-300 hover:text-emerald-200 hover:underline font-bold transition-colors" :href="notification.subheadline">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5 shrink-0">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 6.75V15m6-6v8.25m.503 3.498 4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 0 0-1.006 0L3.622 5.689C3.24 5.88 3 6.27 3 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0Z" />
                                            </svg>
                                            <span v-html="q3tohtml(notification.before)"></span>
                                        </Link>
                                        <span v-else class="ml-1.5" v-html="q3tohtml(notification.before)"></span>
                                        <span class="mx-1.5 text-gray-500">-</span>
                                        <a @click.stop="markSystemRead(notification)" class="inline-flex items-center gap-1 align-middle text-blue-400 hover:text-blue-300 hover:underline font-bold transition-colors" :href="notification.url" target="_blank" rel="noopener noreferrer">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="w-4 h-4 shrink-0 text-red-500">
                                                <path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z" />
                                            </svg>
                                            <span v-html="q3tohtml(notification.headline_localized)"></span>
                                        </a>
                                    </template>
                                    <template v-else-if="notification.type === 'prize_won'">
                                        <span class="text-gray-400">{{ $t('You won a prize:') }}</span>
                                        <span class="ml-1.5 text-yellow-300 group-hover:text-yellow-200 group-hover:underline font-bold transition-colors">{{ notification.headline_localized }}</span>
                                    </template>
                                    <template v-else-if="notification.type === 'comps_report_reply'">
                                        <span class="text-gray-400">{{ $t('An admin answered your comps report:') }}</span>
                                        <span class="ml-1.5 text-blue-300 group-hover:text-blue-200 group-hover:underline font-bold transition-colors break-all">{{ notification.headline_localized }}</span>
                                    </template>
                                    <template v-else-if="notification.type === 'wish_done'">
                                        <span class="text-gray-400">{{ $t('Your wish is done:') }}</span>
                                        <span class="ml-1.5 text-fuchsia-300 group-hover:text-fuchsia-200 group-hover:underline font-bold transition-colors" v-html="q3tohtml(notification.headline_localized)"></span>
                                    </template>
                                    <template v-else-if="notification.type === 'wish_answer' || notification.type === 'wish_reply'">
                                        <span class="text-gray-400">
                                            {{ notification.type === 'wish_answer' ? $t('Your wish needs an answer:') : $t('Reply on a wish:') }}
                                        </span>
                                        <span class="ml-1.5 text-purple-300 group-hover:text-purple-200 group-hover:underline font-bold transition-colors" v-html="q3tohtml(notification.headline_localized)"></span>
                                    </template>
                                    <template v-else>
                                        <span v-if="getNotificationPrefix(notification.type)" class="text-gray-400 mr-1.5">{{ getNotificationPrefix(notification.type) }}</span>
                                        <span v-if="notification.before" class="text-gray-400" v-html="q3tohtml(notification.before)"></span>
                                        <span class="mx-1.5 text-blue-400 group-hover:text-blue-300 group-hover:underline font-bold transition-colors" v-html="q3tohtml(notification.headline_localized)"></span>
                                        <span v-if="notification.after" class="text-gray-400" v-html="q3tohtml(notification.after)"></span>
                                        <template v-if="notification.type === 'alias_suggestion'">
                                            <Link @click.stop="markSystemRead(notification)" class="ml-1.5 inline-flex items-center gap-1 align-middle text-yellow-400 hover:text-yellow-300 hover:underline transition-colors" :href="notification.url">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5 shrink-0">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                                </svg>
                                                {{ $t('Approve / reject') }}
                                            </Link>
                                        </template>
                                    </template>
                                </div>

                                <!-- Read/Unread Toggle -->
                                <button @click.stop="toggleSystemNotificationRead(notification.id)" class="shrink-0 p-1 rounded hover:bg-white/5 transition-all" :title="notification.read ? $t('Mark as unread') : $t('Mark as read')">
                                    <!-- A sealed envelope is unread and asks to be opened; an opened one
                                         is read. The old check mark read as "approve" and the crossed-out
                                         bell as "mute", neither of which is what this button does. -->
                                    <svg v-if="!notification.read" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 text-blue-400">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" />
                                    </svg>
                                    <svg v-else xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 text-gray-500">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 9v.906a2.25 2.25 0 0 1-1.183 1.981l-6.478 3.488M2.25 9v.906a2.25 2.25 0 0 0 1.183 1.981l6.478 3.488m8.839 2.51-4.66-2.51m0 0-1.023-.55a2.25 2.25 0 0 0-2.134 0l-1.022.55m0 0-4.661 2.51m16.5 1.615a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V8.844a2.25 2.25 0 0 1 1.183-1.981l7.5-4.039a2.25 2.25 0 0 1 2.134 0l7.5 4.039a2.25 2.25 0 0 1 1.183 1.98V19.5Z" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Pagination -->
                    <div class="flex justify-center p-4 border-t border-white/5" v-if="systemNotificationsPage?.total > systemNotificationsPage?.per_page && filteredSystemNotifications.length >= systemNotificationsPage?.per_page">
                        <Pagination :current_page="systemNotificationsPage?.current_page" :last_page="systemNotificationsPage?.last_page" :link="systemNotificationsPage?.first_page_url" pageName="system_page" :only="['systemNotificationsPage']" />
                    </div>

                    <!-- Empty State -->
                    <div v-if="filteredSystemNotifications.length === 0" class="p-12 text-center">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-16 h-16 mx-auto text-gray-600 mb-4">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                        </svg>
                        <h3 class="text-xl font-bold text-gray-400 mb-2">{{ $t('No notifications') }}</h3>
                        <p class="text-gray-500">{{ $t('No notifications in this category.') }}</p>
                    </div>
                </div>

            </div>
        </div>

        <div class="h-4"></div>
    </div>
</template>
