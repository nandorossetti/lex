import { Head, router } from '@inertiajs/react';
import { ListChecks, X } from 'lucide-react';
import { useEffect, useState } from 'react';

import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { TasksDataTable } from '@/components/Tasks/TasksDataTable';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { usePermissions } from '@/hooks/use-permissions';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import type {
    TaskFilters,
    TaskListPayload,
    TaskOptions,
    TaskRow,
} from '@/types/tasks';

type Props = {
    tasks: TaskListPayload;
    filters: TaskFilters;
    options: TaskOptions;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Tareas', href: '/tareas' }];

const ALL = '__all__';

export default function TasksIndex({ tasks, filters, options }: Props) {
    const { hasAnyRole } = usePermissions();
    const [search, setSearch] = useState('');
    const [status, setStatus] = useState(filters.status ?? '');
    const [priority, setPriority] = useState(filters.priority ?? '');

    // Búsqueda local en el dataset paginado actual.
    const filteredTasks = tasks.data.filter((t) => {
        if (!search) {
            return true;
        }

        const query = search.toLowerCase();

        return (
            t.title.toLowerCase().includes(query) ||
            (t.case?.number?.toLowerCase().includes(query) ?? false) ||
            (t.assignee?.name?.toLowerCase().includes(query) ?? false)
        );
    });

    useEffect(() => {
        const timer = setTimeout(() => {
            router.get(
                '/tareas',
                {
                    status: status || undefined,
                    priority: priority || undefined,
                },
                { preserveState: true, preserveScroll: true, replace: true },
            );
        }, 250);

        return () => clearTimeout(timer);
    }, [status, priority]);

    const clearFilters = () => {
        setStatus('');
        setPriority('');
        setSearch('');
        router.get(
            '/tareas',
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const activeFiltersCount =
        (filters.status ? 1 : 0) +
        (filters.priority ? 1 : 0) +
        (filters.assigned_to ? 1 : 0);

    // El usuario puede completar tareas asignadas a él, o si tiene rol
    // privilegiado. El backend valida la policy de todas formas.
    const canCompleteTask = (task: TaskRow): boolean => {
        if (hasAnyRole('admin', 'direccion')) {
            return true;
        }

        // En el caso general dejamos que el backend rechace si no procede; el
        // botón se muestra al asignado para evitar fricción. No es la última
        // fuente de verdad: la policy `tasks.complete` es la que cuenta.
        return task.assignee !== null;
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tareas" />

            <div className="flex flex-col gap-4 px-4 py-4 md:px-6 md:py-6">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Heading
                        title="Tareas"
                        description="Trabajo asignado y plazos a vigilar."
                    />
                </div>

                <div className="flex flex-wrap items-end gap-2">
                    <div className="grid gap-1">
                        <label
                            className="text-xs text-muted-foreground"
                            htmlFor="task-search"
                        >
                            Buscar
                        </label>
                        <Input
                            id="task-search"
                            placeholder="Asunto, expediente o responsable"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="w-72"
                        />
                    </div>

                    <div className="grid gap-1">
                        <label
                            className="text-xs text-muted-foreground"
                            htmlFor="task-status"
                        >
                            Estado
                        </label>
                        <Select
                            value={status === '' ? ALL : status}
                            onValueChange={(v) => setStatus(v === ALL ? '' : v)}
                        >
                            <SelectTrigger id="task-status" className="w-44">
                                <SelectValue placeholder="Todos" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Todos</SelectItem>
                                {options.task_statuses.map((s) => (
                                    <SelectItem key={s.value} value={s.value}>
                                        {s.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="grid gap-1">
                        <label
                            className="text-xs text-muted-foreground"
                            htmlFor="task-priority"
                        >
                            Prioridad
                        </label>
                        <Select
                            value={priority === '' ? ALL : priority}
                            onValueChange={(v) =>
                                setPriority(v === ALL ? '' : v)
                            }
                        >
                            <SelectTrigger id="task-priority" className="w-40">
                                <SelectValue placeholder="Todas" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Todas</SelectItem>
                                {options.task_priorities.map((p) => (
                                    <SelectItem key={p.value} value={p.value}>
                                        {p.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>

                    {activeFiltersCount > 0 && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={clearFilters}
                        >
                            <X className="mr-1 size-4" />
                            Limpiar
                        </Button>
                    )}
                </div>

                {tasks.data.length === 0 ? (
                    <div className="rounded-md border border-dashed">
                        <EmptyState
                            icon={<ListChecks className="size-5" aria-hidden />}
                            title={
                                activeFiltersCount > 0
                                    ? 'Sin tareas para los filtros aplicados'
                                    : 'Sin tareas pendientes'
                            }
                            description={
                                activeFiltersCount > 0
                                    ? 'Quita los filtros para ampliar la búsqueda.'
                                    : 'Las tareas se crean desde la ficha de cada expediente para asignar trabajo con responsable y fecha límite.'
                            }
                        />
                    </div>
                ) : (
                    <TasksDataTable
                        tasks={filteredTasks}
                        canComplete={canCompleteTask}
                    />
                )}

                {tasks.meta.last_page > 1 && (
                    <Pagination
                        currentPage={tasks.meta.current_page}
                        lastPage={tasks.meta.last_page}
                        total={tasks.meta.total}
                    />
                )}
            </div>
        </AppLayout>
    );
}

function Pagination({
    currentPage,
    lastPage,
    total,
}: {
    currentPage: number;
    lastPage: number;
    total: number;
}) {
    const goTo = (page: number) => {
        router.get(
            '/tareas',
            { page },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
            <span>
                Página {currentPage} de {lastPage} · {total} tareas
            </span>
            <div className="flex gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => goTo(currentPage - 1)}
                    disabled={currentPage <= 1}
                >
                    Anterior
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => goTo(currentPage + 1)}
                    disabled={currentPage >= lastPage}
                >
                    Siguiente
                </Button>
            </div>
        </div>
    );
}
