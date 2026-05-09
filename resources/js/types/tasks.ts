/**
 * Tipos del módulo Tareas (Fase 6).
 */

import type { EnumOption } from '@/types/clients';

export type TaskStatus =
    | 'pendiente'
    | 'en_curso'
    | 'bloqueada'
    | 'en_revision'
    | 'completada'
    | 'cancelada';

export type TaskPriority = 'baja' | 'normal' | 'alta' | 'urgente';

export type TaskCaseRef = {
    id: number;
    number: string;
    title: string | null;
};

export type TaskAssigneeRef = {
    id: number;
    name: string;
};

export type TaskRow = {
    id: number;
    title: string;
    priority: TaskPriority | null;
    priority_label: string | null;
    status: TaskStatus | null;
    status_label: string | null;
    due_at: string | null;
    completed_at: string | null;
    assignee: TaskAssigneeRef | null;
    case: TaskCaseRef | null;
};

export type TaskListPayload = {
    data: TaskRow[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
};

export type TaskFilters = {
    status: string | null;
    priority: string | null;
    assigned_to: string | null;
};

export type TaskOptions = {
    task_statuses: EnumOption[];
    task_priorities: EnumOption[];
};
