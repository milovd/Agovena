#!/usr/bin/env bash
# Boots a cloud image of OS in QEMU with KVM on a GitHub Ubuntu runner, for the install-matrix
# cases that need a real kernel with SELinux enforcing (Rocky Linux 9 and AlmaLinux 9).
#
#   boot-vm.sh OS     OS: rocky-9 or almalinux-9
#
# Leaves the VM running with SSH for root on 127.0.0.1:$VM_SSH_PORT (key in $VM_DIR/id_ed25519)
# and the repository plus DIST copied to /ci in the VM.

set -Eeuo pipefail

OS="${1:?os}"
REPO="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../../.." && pwd)"
DIST="$(cd -- "${DIST:-$REPO/dist}" && pwd)"
VM_DIR="${VM_DIR:-$REPO/vm}"
VM_SSH_PORT="${VM_SSH_PORT:-2222}"
mkdir -p "$VM_DIR"

# Job logs need a signed-in user; publish why the boot failed as an annotation.
report_failure() {
  local status=$? line=$1 command=$2
  {
    echo "boot-vm.sh $OS failed (exit $status) at line $line: $command"
    [[ -f "$VM_DIR/console.log" ]] && tail -n 40 "$VM_DIR/console.log"
  } > "$VM_DIR/boot-failure.log" 2>&1
  python3 "$REPO/.github/scripts/install/annotate.py" "$OS VM boot" "$VM_DIR/boot-failure.log" || true
}
trap 'report_failure "$LINENO" "$BASH_COMMAND"' ERR

case "$OS" in
  rocky-9) IMAGE_URL="https://dl.rockylinux.org/pub/rocky/9/images/x86_64/Rocky-9-GenericCloud-Base.latest.x86_64.qcow2" ;;
  almalinux-9) IMAGE_URL="https://repo.almalinux.org/almalinux/9/cloud/x86_64/images/AlmaLinux-9-GenericCloud-latest.x86_64.qcow2" ;;
  *) echo "no VM image for $OS" >&2; exit 2 ;;
esac

echo "==> KVM and QEMU"
echo 'KERNEL=="kvm", GROUP="kvm", MODE="0666", OPTIONS+="static_node=kvm"' | sudo tee /etc/udev/rules.d/99-kvm-ci.rules > /dev/null
sudo udevadm control --reload-rules
sudo udevadm trigger --name-match=kvm
# The trigger works asynchronously; wait for it, and set the mode directly if it has not landed.
sudo udevadm settle --timeout=30 || true
if [[ -e /dev/kvm && ! -w /dev/kvm ]]; then
  sudo chmod 0666 /dev/kvm
fi
[[ -w /dev/kvm ]] || { echo "/dev/kvm is not available on this runner" >&2; false; }
# A mirror of the runner can be briefly out of sync (apt-get update exits 100); retry before
# calling the case failed.
for attempt in 1 2 3; do
  if sudo apt-get update -q -o Acquire::Retries=3 > /dev/null; then
    break
  fi
  (( attempt < 3 )) || { echo "apt-get update failed three times" >&2; false; }
  sleep 15
done
sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -q -o Acquire::Retries=3 --no-install-recommends qemu-system-x86 qemu-utils cloud-image-utils > /dev/null

echo "==> Image $IMAGE_URL"
curl -fsSL --retry 3 -o "$VM_DIR/base.qcow2" "$IMAGE_URL"
qemu-img create -q -f qcow2 -b "$VM_DIR/base.qcow2" -F qcow2 "$VM_DIR/disk.qcow2" 20G

ssh-keygen -q -t ed25519 -N '' -f "$VM_DIR/id_ed25519" <<< y > /dev/null
cat > "$VM_DIR/user-data" <<EOF
#cloud-config
disable_root: false
ssh_pwauth: false
ssh_authorized_keys:
  - $(cat "$VM_DIR/id_ed25519.pub")
EOF
printf 'instance-id: agovena-ci\nlocal-hostname: agovena-ci\n' > "$VM_DIR/meta-data"
cloud-localds "$VM_DIR/seed.iso" "$VM_DIR/user-data" "$VM_DIR/meta-data"

echo "==> Boot"
qemu-system-x86_64 -enable-kvm -cpu host -m 4096 -smp 2 \
  -drive "file=$VM_DIR/disk.qcow2,if=virtio" \
  -drive "file=$VM_DIR/seed.iso,if=virtio,format=raw" \
  -netdev "user,id=net0,hostfwd=tcp:127.0.0.1:${VM_SSH_PORT}-:22" -device virtio-net-pci,netdev=net0 \
  -display none -serial "file:$VM_DIR/console.log" -daemonize -pidfile "$VM_DIR/qemu.pid"

ssh_vm() {
  ssh -q -i "$VM_DIR/id_ed25519" -p "$VM_SSH_PORT" -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null \
    -o ConnectTimeout=5 -o BatchMode=yes root@127.0.0.1 "$@"
}
for _ in $(seq 1 120); do
  if ssh_vm true 2> /dev/null; then
    break
  fi
  sleep 5
done
ssh_vm true || { echo "the VM did not come up within 10 minutes" >&2; false; }
ssh_vm 'cloud-init status --wait > /dev/null 2>&1 || true'
echo "VM up: $(ssh_vm 'cat /etc/redhat-release; echo -n "SELinux: "; getenforce')"

echo "==> Copy the repository and the release to /ci"
tar -C "$REPO" --exclude=./vm --exclude=./dist --exclude=./.git -cf - . | ssh_vm 'mkdir -p /ci && tar -C /ci -xf -'
tar -C "$DIST" -cf - . | ssh_vm 'mkdir -p /ci/dist && tar -C /ci/dist -xf -'
ssh_vm "grep -q store.example /etc/hosts || echo '127.0.0.1 store.example' >> /etc/hosts"
