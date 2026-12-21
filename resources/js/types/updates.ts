export type ReleaseInfo = {
    tag: string;
    commit: string | null;
    published_at: string | null;
    notes: string | null;
    url: string | null;
};

export type AppUpdateStatus =
    'pending' | 'running' | 'completed' | 'failed' | 'rolled_back';

export type AppUpdateStep = {
    key: string;
    status: 'pending' | 'running' | 'completed' | 'failed';
    started_at: string | null;
    finished_at: string | null;
};

export type AppUpdate = {
    id: number;
    status: AppUpdateStatus;
    from_release: string | null;
    to_release: string;
    steps: AppUpdateStep[];
    log: string | null;
    error_message: string | null;
    requester: { id: number; name: string } | null;
    started_at: string | null;
    finished_at: string | null;
    created_at: string;
};
