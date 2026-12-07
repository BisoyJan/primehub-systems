import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { AudienceRole, AudienceUser } from '@/types/knowledge-base';
import { useMemo, useState } from 'react';

interface Props {
    roles: AudienceRole[];
    users: AudienceUser[];
    restricted: boolean;
    selectedRoles: string[];
    selectedUserIds: number[];
    onRestrictedChange: (restricted: boolean) => void;
    onRolesChange: (roles: string[]) => void;
    onUserIdsChange: (userIds: number[]) => void;
    error?: string;
}

export default function AudiencePicker({
    roles,
    users,
    restricted,
    selectedRoles,
    selectedUserIds,
    onRestrictedChange,
    onRolesChange,
    onUserIdsChange,
    error,
}: Props) {
    const [search, setSearch] = useState('');
    const shown = useMemo(() => {
        const term = search.trim().toLowerCase();

        return term
            ? users.filter(
                  (user) =>
                      user.name.toLowerCase().includes(term) ||
                      user.role.toLowerCase().includes(term),
              )
            : users;
    }, [users, search]);
    const selectable = shown.filter(
        (user) => !selectedRoles.includes(user.role),
    );
    const allShownSelected =
        selectable.length > 0 &&
        selectable.every((user) => selectedUserIds.includes(user.id));

    return (
        <fieldset className="space-y-3">
            <legend className="mb-2 text-sm font-medium">
                Who can read this article
            </legend>
            <label className="flex items-start gap-2 text-sm">
                <input
                    type="checkbox"
                    className="mt-1"
                    checked={restricted}
                    onChange={(event) =>
                        onRestrictedChange(event.target.checked)
                    }
                />
                <span>
                    Only specific users
                    <span className="block text-xs leading-5 text-muted-foreground">
                        Leave unticked to let everyone with Knowledge Base
                        access read it.
                    </span>
                </span>
            </label>
            {restricted && (
                <div className="space-y-5 rounded-md border p-4">
                    <p className="text-xs leading-5 text-muted-foreground">
                        Applies as soon as you save the draft, including to the
                        published article. The author, Super Admin, Admin, and
                        IT can always read it.
                    </p>
                    <fieldset className="space-y-2">
                        <legend className="text-sm font-medium">Roles</legend>
                        <p className="text-xs leading-5 text-muted-foreground">
                            Everyone in a ticked role, including people who join
                            it later.
                        </p>
                        <div className="flex flex-wrap gap-3">
                            {roles.map((role) => (
                                <label
                                    key={role.name}
                                    className="flex items-center gap-2 rounded-md border px-3 py-2 text-sm"
                                >
                                    <input
                                        type="checkbox"
                                        checked={selectedRoles.includes(
                                            role.name,
                                        )}
                                        onChange={(event) =>
                                            onRolesChange(
                                                event.target.checked
                                                    ? [
                                                          ...selectedRoles,
                                                          role.name,
                                                      ]
                                                    : selectedRoles.filter(
                                                          (name) =>
                                                              name !==
                                                              role.name,
                                                      ),
                                            )
                                        }
                                    />
                                    {role.name}
                                    <span className="text-xs text-muted-foreground tabular-nums">
                                        ({role.count})
                                    </span>
                                </label>
                            ))}
                        </div>
                    </fieldset>
                    <fieldset className="space-y-2">
                        <legend className="text-sm font-medium">Users</legend>
                        <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                            <Input
                                type="search"
                                aria-label="Search users by name or role"
                                placeholder="Search by name or role"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter')
                                        event.preventDefault();
                                }}
                                className="sm:max-w-xs"
                            />
                            <div className="flex gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="flex-1 sm:flex-none"
                                    disabled={selectable.length === 0}
                                    onClick={() => {
                                        const ids = selectable.map(
                                            (user) => user.id,
                                        );
                                        onUserIdsChange(
                                            allShownSelected
                                                ? selectedUserIds.filter(
                                                      (id) => !ids.includes(id),
                                                  )
                                                : [
                                                      ...new Set([
                                                          ...selectedUserIds,
                                                          ...ids,
                                                      ]),
                                                  ],
                                        );
                                    }}
                                >
                                    {allShownSelected
                                        ? 'Untick all shown'
                                        : 'Tick all shown'}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="flex-1 sm:flex-none"
                                    disabled={selectedUserIds.length === 0}
                                    onClick={() => onUserIdsChange([])}
                                >
                                    Clear users
                                </Button>
                            </div>
                        </div>
                        <p
                            className="text-xs text-muted-foreground tabular-nums"
                            aria-live="polite"
                        >
                            {selectedUserIds.length}{' '}
                            {selectedUserIds.length === 1 ? 'user' : 'users'}{' '}
                            ticked individually
                        </p>
                        {shown.length === 0 ? (
                            <p className="rounded-md border border-dashed p-4 text-center text-sm text-muted-foreground">
                                No users match this search.
                            </p>
                        ) : (
                            <ul className="max-h-72 divide-y overflow-y-auto rounded-md border">
                                {shown.map((user) => {
                                    const viaRole = selectedRoles.includes(
                                        user.role,
                                    );

                                    return (
                                        <li key={user.id}>
                                            <label className="flex items-center gap-3 px-3 py-2 text-sm">
                                                <input
                                                    type="checkbox"
                                                    disabled={viaRole}
                                                    checked={
                                                        viaRole ||
                                                        selectedUserIds.includes(
                                                            user.id,
                                                        )
                                                    }
                                                    onChange={(event) =>
                                                        onUserIdsChange(
                                                            event.target.checked
                                                                ? [
                                                                      ...selectedUserIds,
                                                                      user.id,
                                                                  ]
                                                                : selectedUserIds.filter(
                                                                      (id) =>
                                                                          id !==
                                                                          user.id,
                                                                  ),
                                                        )
                                                    }
                                                />
                                                <span className="min-w-0 flex-1">
                                                    <span className="block break-words">
                                                        {user.name}
                                                    </span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {viaRole
                                                            ? `Included by role: ${user.role}`
                                                            : user.role}
                                                    </span>
                                                </span>
                                            </label>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </fieldset>
                </div>
            )}
            <InputError message={error} />
        </fieldset>
    );
}
