import type { HrTone } from '@/lib/hr-ui';

export type Participant = {
    id: string;
    workerId: string;
    name: string;
    role: string;
    status: 'registered' | 'attended' | 'absent';
    documentId: string | null;
    /** Why this viewer may not record it: their own, or a Director's. */
    refusal: string | null;
};
export type Training = {
    id: string;
    title: string;
    type: string;
    provider: string;
    heldOn: string;
    hours: number;
    costSen: number;
    hrdClaimable: boolean;
    cancelled: boolean;
    lockVersion: number;
    participants: Participant[];
};
export type Person = {
    id: string;
    name: string;
    role: string;
    branch: string | null;
};
export type OwnTraining = {
    id: string;
    title: string;
    provider: string;
    heldOn: string;
    hours: number;
    status: Participant['status'];
    documentId: string | null;
};
export type TrainingStatus = 'planned' | 'pending' | 'completed' | 'cancelled';

export const TRAINING_STATUS: Record<
    TrainingStatus,
    { label: string; tone: HrTone }
> = {
    planned: { label: 'Planned', tone: 'blue' },
    pending: { label: 'Attendance pending', tone: 'amber' },
    completed: { label: 'Completed', tone: 'green' },
    cancelled: { label: 'Cancelled', tone: 'grey' },
};
export const ATTENDANCE: Record<
    Participant['status'],
    { label: string; tone: HrTone }
> = {
    registered: { label: 'Registered', tone: 'blue' },
    attended: { label: 'Attended', tone: 'green' },
    absent: { label: 'Absent', tone: 'red' },
};

/** Planned until its date, then pending until everyone is marked. */
export const trainingStatus = (
    t: Pick<Training, 'cancelled' | 'heldOn'> & {
        participants: Pick<Participant, 'status'>[];
    },
    today: string,
): TrainingStatus =>
    t.cancelled
        ? 'cancelled'
        : t.heldOn > today
          ? 'planned'
          : t.participants.some((p) => p.status === 'registered')
            ? 'pending'
            : 'completed';

export const peopleWords = (t: Training, status: TrainingStatus) => {
    const all = t.participants.length;

    return status === 'completed'
        ? `${t.participants.filter((p) => p.status === 'attended').length} of ${all} attended`
        : `${all} registered`;
};
export const hoursWords = (hours: number) =>
    `${hours} ${hours === 1 ? 'hour' : 'hours'}`;
