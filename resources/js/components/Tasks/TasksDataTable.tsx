/**
 * Tabla de tareas con `@tanstack/react-table`.
 *
 * El servidor envía paginación + filtros y aquí solo renderizamos. La
 * ordenación cliente es opcional (solo afecta a la vista actual; el
 * dataset completo lo controla server-side).
 */
import { Link, router } from '@inertiajs/react';
import {
    flexRender,
    getCoreRowModel,
    getSortedRowModel,
    useReactTable,
} from '@tanstack/react-table';
import type { ColumnDef, SortingState } from '@tanstack/react-table';
import { CheckCircle2, ChevronDown, ChevronUp } from 'lucide-react';
import { useState } from 'react';

import { TaskPriorityBadge } from '@/components/Tasks/TaskPriorityBadge';
import { TaskStatusBadge } from '@/components/Tasks/TaskStatusBadge';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import type { TaskRow } from '@/types/tasks';

type Props = {
    tasks: TaskRow[];
    canComplete: (task: TaskRow) => boolean;
};

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    try {
        return new Date(value).toLocaleDateString('es-ES');
    } catch {
        return value;
    }
}

function isOverdue(dueAt: string | null, completedAt: string | null): boolean {
    if (!dueAt || completedAt) {
        return false;
    }

    return new Date(dueAt).getTime() < Date.now();
}

export function TasksDataTable({ tasks, canComplete }: Props) {
    const initials = useInitials();
    const [sorting, setSorting] = useState<SortingState>([
        { id: 'due_at', desc: false },
    ]);

    const columns: ColumnDef<TaskRow>[] = [
        {
            accessorKey: 'due_at',
            header: 'Vencimiento',
            cell: ({ row }) => {
                const overdue = isOverdue(
                    row.original.due_at,
                    row.original.completed_at,
                );

                return (
                    <span
                        className={cn(
                            'text-sm whitespace-nowrap',
                            overdue
                                ? 'font-medium text-red-700 dark:text-red-400'
                                : '',
                        )}
                    >
                        {formatDate(row.original.due_at)}
                    </span>
                );
            },
            sortingFn: (a, b) => {
                const aDate = a.original.due_at
                    ? new Date(a.original.due_at).getTime()
                    : Number.POSITIVE_INFINITY;
                const bDate = b.original.due_at
                    ? new Date(b.original.due_at).getTime()
                    : Number.POSITIVE_INFINITY;

                return aDate - bDate;
            },
        },
        {
            id: 'case',
            header: 'Expediente',
            cell: ({ row }) => {
                if (!row.original.case) {
                    return (
                        <span className="text-xs text-muted-foreground">—</span>
                    );
                }

                return (
                    <Link
                        href={`/expedientes/${row.original.case.id}`}
                        className="font-mono text-xs text-primary underline-offset-4 hover:underline"
                    >
                        {row.original.case.number}
                    </Link>
                );
            },
        },
        {
            accessorKey: 'title',
            header: 'Asunto',
            cell: ({ row }) => (
                <span className="line-clamp-2 text-sm">
                    {row.original.title}
                </span>
            ),
        },
        {
            accessorKey: 'priority',
            header: 'Prioridad',
            cell: ({ row }) => (
                <TaskPriorityBadge
                    priority={row.original.priority}
                    label={row.original.priority_label}
                />
            ),
        },
        {
            accessorKey: 'status',
            header: 'Estado',
            cell: ({ row }) => (
                <TaskStatusBadge
                    status={row.original.status}
                    label={row.original.status_label}
                />
            ),
        },
        {
            id: 'assignee',
            header: 'Responsable',
            cell: ({ row }) => {
                if (!row.original.assignee) {
                    return (
                        <span className="text-xs text-muted-foreground">—</span>
                    );
                }

                return (
                    <span className="inline-flex items-center gap-2 text-sm">
                        <Avatar className="size-6">
                            <AvatarFallback className="text-[10px]">
                                {initials(row.original.assignee.name)}
                            </AvatarFallback>
                        </Avatar>
                        <span className="truncate">
                            {row.original.assignee.name}
                        </span>
                    </span>
                );
            },
        },
        {
            id: 'actions',
            header: () => <span className="sr-only">Acciones</span>,
            cell: ({ row }) => {
                const task = row.original;
                const completed = task.status === 'completada';

                if (completed || !canComplete(task)) {
                    return null;
                }

                return (
                    <Button
                        size="sm"
                        variant="outline"
                        aria-label="Marcar tarea como completada"
                        onClick={() => {
                            router.post(
                                `/tareas/${task.id}/completar`,
                                {},
                                { preserveScroll: true },
                            );
                        }}
                    >
                        <CheckCircle2 className="mr-1 size-4" />
                        Completar
                    </Button>
                );
            },
        },
    ];

    const table = useReactTable({
        data: tasks,
        columns,
        getCoreRowModel: getCoreRowModel(),
        getSortedRowModel: getSortedRowModel(),
        state: { sorting },
        onSortingChange: setSorting,
    });

    if (tasks.length === 0) {
        return (
            <div className="rounded-md border border-dashed py-12 text-center text-sm text-muted-foreground">
                Sin tareas con los filtros actuales.
            </div>
        );
    }

    return (
        <div className="rounded-md border">
            <Table>
                <TableHeader>
                    {table.getHeaderGroups().map((headerGroup) => (
                        <TableRow key={headerGroup.id}>
                            {headerGroup.headers.map((header) => {
                                const canSort = header.column.getCanSort();
                                const sorted = header.column.getIsSorted();

                                return (
                                    <TableHead key={header.id}>
                                        {header.isPlaceholder ? null : canSort ? (
                                            <button
                                                type="button"
                                                onClick={header.column.getToggleSortingHandler()}
                                                className="inline-flex items-center gap-1 text-left font-medium hover:text-foreground"
                                            >
                                                {flexRender(
                                                    header.column.columnDef
                                                        .header,
                                                    header.getContext(),
                                                )}
                                                {sorted === 'asc' && (
                                                    <ChevronUp
                                                        className="size-3"
                                                        aria-hidden
                                                    />
                                                )}
                                                {sorted === 'desc' && (
                                                    <ChevronDown
                                                        className="size-3"
                                                        aria-hidden
                                                    />
                                                )}
                                            </button>
                                        ) : (
                                            flexRender(
                                                header.column.columnDef.header,
                                                header.getContext(),
                                            )
                                        )}
                                    </TableHead>
                                );
                            })}
                        </TableRow>
                    ))}
                </TableHeader>
                <TableBody>
                    {table.getRowModel().rows.map((row) => (
                        <TableRow key={row.id}>
                            {row.getVisibleCells().map((cell) => (
                                <TableCell key={cell.id}>
                                    {flexRender(
                                        cell.column.columnDef.cell,
                                        cell.getContext(),
                                    )}
                                </TableCell>
                            ))}
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}
